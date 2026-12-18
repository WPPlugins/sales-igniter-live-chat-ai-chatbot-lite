<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Conversations;

use DateTimeImmutable;
use Silc\Vendor\Psr\Clock\ClockInterface;
use Silc\Vendor\Psr\Log\LoggerInterface;
use Silc\Vendor\Psr\Log\NullLogger;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Audience;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Author;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Channel;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ConversationState;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Delivery;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Ids;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;
use Silc\Vendor\SalesIgniter\ConversationCore\Exception\NotAllowed;
use Silc\Vendor\SalesIgniter\ConversationCore\Exception\NotFound;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ConversationStore;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\TransactionRunner;
use Silc\Vendor\SalesIgniter\ConversationCore\Realtime\Events;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\SystemMessage;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\TransitionResult;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\Transitions;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\TurnGuard;

/**
 * The conversation workflow: start, post messages (contact, operator, AI, system), state changes through the
 * Transitions, read cursors and the live-wait tick. Every change runs in a transaction on a freshly locked row and
 * is published (ids and states only) after it commits.
 */
final class ConversationService
{
    public const SEND_AUTO = 'auto';

    public const SEND_CHAT = 'chat';

    public const SEND_EMAIL_NOW = 'email_now';

    private ?DeliveryHook $delivery = null;

    private ?int $transcriptDelayMinutes = null;

    /** @var list<ConversationObserver> */
    private array $observers = [];

    public function __construct(
        private readonly ConversationStore $store,
        private readonly Transitions $transitions,
        private readonly Events $events,
        private readonly TransactionRunner $tx,
        private readonly ClockInterface $clock,
        private readonly ReplyTokens $replyTokens,
        private readonly TurnGuard $guard = new TurnGuard(),
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /** @internal wired by Core when continuity is available */
    public function setDeliveryHook(?DeliveryHook $hook): void
    {
        $this->delivery = $hook;
    }

    /** Help Desk and others hear about every message and state change after it is stored (once per observer). */
    public function addObserver(ConversationObserver $observer): void
    {
        foreach ($this->observers as $known) {
            if ($known === $observer) {
                return;
            }
        }
        $this->observers[] = $observer;
    }

    private function notifyPosted(Posted $posted): Posted
    {
        foreach ($this->observers as $observer) {
            try {
                $observer->posted($posted);
            } catch (\Throwable $e) {
                $this->logger->error('conversation-core: an observer failed after a message', ['conversation' => $posted->conversation->publicId, 'error' => $e->getMessage()]);
            }
        }

        return $posted;
    }

    private function notifyChanged(Changed $changed): Changed
    {
        if (! $changed->changed()) {
            return $changed;
        }
        foreach ($this->observers as $observer) {
            try {
                $observer->changed($changed);
            } catch (\Throwable $e) {
                $this->logger->error('conversation-core: an observer failed after a change', ['conversation' => $changed->conversation->publicId, 'error' => $e->getMessage()]);
            }
        }

        return $changed;
    }

    /** @internal wired by Core when transcripts are on: every public message moves the transcript to now + delay */
    public function setTranscriptDelay(?int $minutes): void
    {
        $this->transcriptDelayMinutes = $minutes !== null ? max(1, $minutes) : null;
    }

    /** @return array<string, DateTimeImmutable> */
    private function transcriptChange(DateTimeImmutable $now): array
    {
        return $this->transcriptDelayMinutes === null ? [] : ['transcriptDueAt' => $now->modify('+' . $this->transcriptDelayMinutes . ' minutes')];
    }

    // ---- reading ---------------------------------------------------------------------------------------------

    public function get(int $id): Conversation
    {
        return $this->store->find($id) ?? throw NotFound::conversation($id);
    }

    public function findByPublicId(string $publicId): ?Conversation
    {
        return $this->store->findByPublicId($publicId);
    }

    /** @return list<Message> */
    public function messages(Conversation $conversation, int $afterSeq = 0, int $limit = 500, bool $forContact = false): array
    {
        $messages = $this->store->messages($conversation->requireId(), $afterSeq, $limit);
        if (! $forContact) {
            return $messages;
        }

        return array_values(array_filter($messages, static fn (Message $m): bool => $m->isVisibleToContact()));
    }

    // ---- starting --------------------------------------------------------------------------------------------

    public function start(
        ?int $contactId,
        ?int $originDeviceId,
        Handler $handler = Handler::Ai,
        ?int $assigneeId = null,
        ?string $subject = null,
        Channel $channel = Channel::Chat,
        ?string $aiAgent = null,
    ): Conversation {
        $now = $this->now();
        $state = $this->transitions->start($handler, $assigneeId);
        $conversation = $this->tx->run(function () use ($contactId, $originDeviceId, $state, $subject, $channel, $aiAgent, $now): Conversation {
            $draft = new Conversation(
                id: null,
                publicId: Ids::ulid($now),
                contactId: $contactId,
                originDeviceId: $originDeviceId,
                status: $state->status,
                handler: $state->handler,
                ref: $this->uniqueRef(),
                assigneeId: $state->assigneeId,
                aiAgent: $aiAgent,
                subject: $subject !== null ? mb_substr(trim($subject), 0, 200) : null,
                lastChannel: $channel === Channel::Email ? Channel::Email : Channel::Chat,
                createdAt: $now,
                lastMessageAt: $now,
            );

            return $this->store->create($this->replyTokens->apply($draft));
        });
        $this->events->conversationChanged($conversation);

        return $conversation;
    }

    // ---- posting ---------------------------------------------------------------------------------------------

    /**
     * The contact wrote (chat or email). A resolved conversation reopens with `reopenAs` (routing's choice), a
     * snoozed one reopens; email arriving while the AI doesn't answer email unassigns an AI-handled conversation.
     *
     * @param array<string, mixed> $meta
     */
    public function postFromContact(
        Conversation $conversation,
        string $text,
        Channel $channel = Channel::Chat,
        array $meta = [],
        Handler $reopenAs = Handler::Ai,
        bool $aiAnswersEmail = false,
        ?string $html = null,
        ?string $emailMessageId = null,
        ?string $emailInReplyTo = null,
        ?int $inboundId = null,
        Audience $audience = Audience::Public,
    ): Posted {
        $now = $this->now();
        [$fresh, $result, $system, $message] = $this->tx->run(function () use ($conversation, $text, $channel, $meta, $reopenAs, $aiAnswersEmail, $html, $emailMessageId, $emailInReplyTo, $inboundId, $audience, $now): array {
            $fresh = $this->lock($conversation);
            $result = null;
            $system = [];
            if ($audience === Audience::Public) {
                $result = $channel === Channel::Email
                    ? $this->transitions->inboundEmail($fresh->state(), $aiAnswersEmail)
                    : $this->transitions->contactMessage($fresh->state(), $reopenAs);
                [$fresh, $system] = $this->applyInTx($fresh, $result, $now);
            }
            $message = $this->store->appendMessage(new Message(
                id: null,
                conversationId: $fresh->requireId(),
                seq: 0,
                author: Author::Contact,
                channel: $channel === Channel::Email ? Channel::Email : Channel::Chat,
                audience: $audience,
                bodyText: $text,
                delivery: $channel === Channel::Email ? Delivery::ReceivedEmail : Delivery::Received,
                authorId: $fresh->contactId,
                bodyHtml: $html,
                meta: $meta,
                emailMessageId: $emailMessageId,
                emailInReplyTo: $emailInReplyTo,
                inboundId: $inboundId,
                createdAt: $now,
            ));
            if ($audience === Audience::Public) {
                $fresh = $this->store->update($fresh->with([
                    'lastChannel' => $channel === Channel::Email ? Channel::Email : Channel::Chat,
                    'lastMessageAt' => $now,
                ] + $this->transcriptChange($now)));
            }

            return [$fresh, $result, $system, $message];
        });
        $this->publishChange($fresh, $result, $system);
        $this->events->messageCreated($fresh, $message);

        return $this->notifyPosted(new Posted($fresh, $message, $system, $result));
    }

    /**
     * An operator replies (public) or writes a note. A public reply takes the conversation over when it isn't
     * already this operator's ("typing a reply takes over"). `sendAs`: auto, chat (chat only) or email_now.
     *
     * @param array<string, mixed> $meta
     */
    public function postFromOperator(
        Conversation $conversation,
        int $operatorId,
        string $operatorName,
        string $text,
        bool $note = false,
        array $meta = [],
        string $sendAs = self::SEND_AUTO,
        ?string $html = null,
    ): Posted {
        if (! in_array($sendAs, [self::SEND_AUTO, self::SEND_CHAT, self::SEND_EMAIL_NOW], true)) {
            throw new \InvalidArgumentException('Unknown send-as ' . $sendAs);
        }
        $now = $this->now();
        [$fresh, $result, $system, $message] = $this->tx->run(function () use ($conversation, $operatorId, $operatorName, $text, $note, $meta, $sendAs, $html, $now): array {
            $fresh = $this->lock($conversation);
            $result = null;
            $system = [];
            if (! $note) {
                $result = $this->transitions->takeOver($fresh->state(), $operatorId, $operatorName);
                [$fresh, $system] = $this->applyInTx($fresh, $result, $now);
            }
            if (! $note && $sendAs !== self::SEND_AUTO) {
                $meta['send_as'] = $sendAs;
            }
            $message = $this->store->appendMessage(new Message(
                id: null,
                conversationId: $fresh->requireId(),
                seq: 0,
                author: Author::Operator,
                channel: $note ? Channel::Note : Channel::Chat,
                audience: $note ? Audience::Internal : Audience::Public,
                bodyText: $text,
                delivery: $note ? Delivery::None : Delivery::PendingChat,
                authorId: $operatorId,
                bodyHtml: $html,
                meta: $meta + ['author_name' => $operatorName],
                createdAt: $now,
            ));
            if (! $note && $this->transcriptDelayMinutes !== null) {
                $fresh = $this->store->update($fresh->with(['lastMessageAt' => $now] + $this->transcriptChange($now)));
            }

            return [$fresh, $result, $system, $message];
        });
        $this->publishChange($fresh, $result, $system);
        $this->events->messageCreated($fresh, $message);
        if (! $note && $this->delivery !== null) {
            $fresh = $this->delivery->afterOutgoing($fresh, $message, $sendAs);
        }

        return $this->notifyPosted(new Posted($fresh, $message, $system, $result));
    }

    /**
     * The AI's finished answer. The turn guard is checked again on a freshly locked row: when a person took over
     * meanwhile (or the chat closed), the answer is dropped and null is returned.
     *
     * @param array<string, mixed> $meta model, tokens, cost, latency, citations…
     */
    public function postFromAi(Conversation $conversation, string $text, array $meta = [], ?string $agentName = null): ?Posted
    {
        $now = $this->now();
        $saved = $this->tx->run(function () use ($conversation, $text, $meta, $agentName, $now): ?array {
            $fresh = $this->lock($conversation);
            if (! $this->guard->mayAiAnswer($fresh->state())) {
                return null;
            }
            $message = $this->store->appendMessage(new Message(
                id: null,
                conversationId: $fresh->requireId(),
                seq: 0,
                author: Author::Ai,
                channel: Channel::Chat,
                audience: Audience::Public,
                bodyText: $text,
                delivery: Delivery::PendingChat,
                meta: $meta + ($agentName !== null ? ['author_name' => $agentName] : []),
                createdAt: $now,
            ));
            if ($this->transcriptDelayMinutes !== null) {
                $fresh = $this->store->update($fresh->with(['lastMessageAt' => $now] + $this->transcriptChange($now)));
            }

            return [$fresh, $message];
        });
        if ($saved === null) {
            $this->logger->info('conversation-core: AI answer dropped by the turn guard', ['conversation' => $conversation->publicId]);

            return null;
        }
        [$fresh, $message] = $saved;
        $this->events->messageCreated($fresh, $message);
        if ($this->delivery !== null) {
            $fresh = $this->delivery->afterOutgoing($fresh, $message, self::SEND_AUTO);
        }

        return $this->notifyPosted(new Posted($fresh, $message));
    }

    /**
     * An operator accepts a flagged email (a reply token used by a different sender, stored as an internal note): its
     * text is posted as the contact's email message (the contact sees it, routing runs as for any reply, a resolved
     * conversation reopens for a person), the note is marked accepted, and an internal line says who accepted it.
     * Accepting twice is refused. The platform copies the note's files to the new message.
     */
    public function acceptFlagged(Conversation $conversation, int $seq, int $operatorId, string $operatorName): Posted
    {
        $flagged = $this->tx->run(function () use ($conversation, $seq): Message {
            $this->lock($conversation);
            $message = $this->store->findMessageBySeq($conversation->requireId(), $seq);
            if ($message === null || $message->flag() !== Message::FLAG_SENDER_MISMATCH || $message->audience !== Audience::Internal) {
                throw new NotAllowed('This message is not waiting to be accepted.');
            }
            $this->store->updateMessage($message->with(['meta' => ['flag' => Message::FLAG_SENDER_MISMATCH_ACCEPTED] + $message->meta]));

            return $message;
        });
        $meta = array_intersect_key($flagged->meta, array_flip(['via', 'from', 'from_name', 'subject', 'reply_cut', 'attachments_dropped', 'thread_via']));
        $meta['accepted_by'] = $operatorId;
        $meta['accepted_from_seq'] = $flagged->seq;
        try {
            $posted = $this->postFromContact(
                $conversation,
                $flagged->bodyText,
                Channel::Email,
                $meta,
                reopenAs: Handler::Human,
                html: $flagged->bodyHtml,
                inboundId: $flagged->inboundId,
            );
        } catch (\Throwable $e) {
            $this->store->updateMessage($flagged);

            throw $e;
        }
        $from = is_string($flagged->meta['from'] ?? null) ? $flagged->meta['from'] : 'another address';
        $this->appendEvent($posted->conversation, sprintf('%s accepted the email from %s', $operatorName, $from), Audience::Internal, ['key' => 'email_accepted', 'operator_id' => $operatorId]);

        return $posted;
    }

    /**
     * A system or event line (e.g. "Arrived from google.com", "Out-of-office reply received").
     *
     * @param array<string, mixed> $meta
     */
    public function appendEvent(Conversation $conversation, string $text, Audience $audience = Audience::Internal, array $meta = []): Message
    {
        $message = $this->store->appendMessage($this->systemMessage($conversation, new SystemMessage((string) ($meta['key'] ?? 'event'), $text, $audience), $this->now(), $meta));
        $this->events->messageCreated($conversation, $message);

        return $message;
    }

    // ---- state changes ---------------------------------------------------------------------------------------

    /**
     * Could a reply reach this conversation's contact by email? False when the platform has no email channel. Ask this
     * before telling anyone a reply comes by email.
     */
    public function canEmail(Conversation $conversation): bool
    {
        return $this->delivery !== null && $this->delivery->canEmail($conversation);
    }

    public function askForPerson(Conversation $conversation, bool $operatorAvailable): Changed
    {
        $now = $this->now();
        $canEmail = $this->canEmail($conversation);

        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->askForPerson($s, $operatorAvailable, $now, $canEmail));
    }

    public function takeOver(Conversation $conversation, int $operatorId, string $operatorName): Changed
    {
        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->takeOver($s, $operatorId, $operatorName));
    }

    public function assign(Conversation $conversation, ?int $operatorId, string $operatorName = ''): Changed
    {
        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->assign($s, $operatorId, $operatorName));
    }

    public function handBack(Conversation $conversation, ?string $note = null, string $operatorName = ''): Changed
    {
        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->handBack($s, $note, $operatorName));
    }

    public function resolve(Conversation $conversation): Changed
    {
        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->resolve($s));
    }

    public function snooze(Conversation $conversation): Changed
    {
        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->snooze($s));
    }

    public function reopen(Conversation $conversation): Changed
    {
        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->reopen($s));
    }

    // ---- the AI step-in (0.3) -------------------------------------------------------------------------------

    /**
     * Starts the step-in clock after a contact's chat message or a request for a person (quiet). The platform calls
     * it only when the AI may step in (switched on, a key, budget, its routing rules) and a person is online;
     * `operatorReplied`: an operator already replied in this stretch of the conversation.
     */
    public function armAiStepIn(Conversation $conversation, bool $operatorReplied = false): Changed
    {
        $now = $this->now();

        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->armAiStepIn($s, $now, $operatorReplied));
    }

    /**
     * The deadline passed: the AI steps in (signal `ai_stepped_in`; the platform then has it answer), or waits once
     * more for an operator who is typing. Safe to call from several processes at once: the row lock lets one win.
     */
    public function aiStepIn(Conversation $conversation, bool $operatorTyping = false, string $operatorName = ''): Changed
    {
        $now = $this->now();

        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->aiStepIn($s, $now, $operatorTyping, $operatorName));
    }

    /** Drops the deadline and ends the AI's help (the AI is off, out of budget, or its rules say no). Quiet. */
    public function cancelAiStepIn(Conversation $conversation): Changed
    {
        return $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->cancelAiStepIn($s));
    }

    /** @return list<Conversation> open conversations whose step-in deadline has passed, earliest first */
    public function dueAiStepIns(?DateTimeImmutable $now = null, int $limit = 50): array
    {
        return $this->store->dueAiStepIns($now ?? $this->now(), $limit);
    }

    /** Applies any transition function to a freshly locked conversation. */
    public function mutate(Conversation $conversation, callable $transition): Changed
    {
        $now = $this->now();
        [$fresh, $result, $messages] = $this->tx->run(function () use ($conversation, $transition, $now): array {
            $fresh = $this->lock($conversation);
            /** @var TransitionResult $result */
            $result = $transition($fresh->state());
            [$fresh, $messages] = $this->applyInTx($fresh, $result, $now);

            return [$fresh, $result, $messages];
        });
        $this->publishChange($fresh, $result, $messages);

        return $this->notifyChanged(new Changed($fresh, $result, $messages));
    }

    /**
     * The contact's read cursor moved (the widget showed messages up to `seq`). Outgoing messages up to it become
     * `read`; continuity cancels a digest that has nothing left to send.
     *
     * 0.6: every outgoing message the cursor passes gets `readAt` (when it was seen in the chat), emailed ones too, whose
     * delivery stays `emailed`: the inbox can say "Emailed … · Seen in chat …". Their change is published as well.
     */
    public function markRead(Conversation $conversation, int $seq): Conversation
    {
        $now = $this->now();
        [$fresh, $changed] = $this->tx->run(function () use ($conversation, $seq, $now): array {
            $fresh = $this->lock($conversation);
            $seq = min($seq, $this->store->lastSeq($fresh->requireId()));
            if ($seq <= $fresh->contactLastReadSeq) {
                return [$fresh, []];
            }
            $readSeqs = [];
            $stamp = [];
            foreach ($this->store->messages($fresh->requireId(), $fresh->contactLastReadSeq, max(1, $seq - $fresh->contactLastReadSeq)) as $m) {
                if ($m->seq > $seq || ! $m->isOutgoing()) {
                    continue;
                }
                if ($m->delivery->isUnseen()) {
                    $readSeqs[] = $m->seq;
                }
                if ($m->readAt === null) {
                    $stamp[] = $m;
                }
            }
            if ($readSeqs !== []) {
                $this->store->setDelivery($fresh->requireId(), $readSeqs, Delivery::Read);
            }
            $changed = [];
            foreach ($readSeqs as $s) {
                $changed[$s] = Delivery::Read;
            }
            foreach ($stamp as $m) {
                $delivery = isset($changed[$m->seq]) ? Delivery::Read : $m->delivery;
                $this->store->updateMessage($m->with(['delivery' => $delivery, 'readAt' => $now]));
                $changed[$m->seq] = $delivery;
            }
            $fresh = $this->store->update($fresh->with(['contactLastReadSeq' => $seq]));
            ksort($changed);

            return [$fresh, $changed];
        });
        foreach ($changed as $s => $delivery) {
            $this->events->deliveryChanged($fresh, $s, $delivery->value);
        }
        if ($this->delivery !== null) {
            $fresh = $this->delivery->afterRead($fresh);
        }

        return $fresh;
    }

    /**
     * Ends live waits that ran out (called by `Core::tick`). Each returned change carries the `escalate` signal:
     * the platform alerts the team (and may open a follow-up ticket).
     *
     * @return list<Changed>
     */
    public function expireLiveWaits(?DateTimeImmutable $now = null, int $limit = 50): array
    {
        $now ??= $this->now();
        $changes = [];
        foreach ($this->store->expiredLiveWaits($now, $limit) as $conversation) {
            $canEmail = $this->canEmail($conversation);
            $change = $this->mutate($conversation, fn (ConversationState $s) => $this->transitions->liveWaitExpired($s, $now, $canEmail));
            if ($change->changed()) {
                $this->events->escalationCreated($change->conversation, 'live_wait_expired');
                $changes[] = $change;
            }
        }

        return $changes;
    }

    /** Stores continuity or email columns the planner changed (no state change, nothing published). */
    public function save(Conversation $conversation): Conversation
    {
        return $this->store->update($conversation);
    }

    // ---- internals -------------------------------------------------------------------------------------------

    private function lock(Conversation $conversation): Conversation
    {
        return $this->store->findForUpdate($conversation->requireId()) ?? throw NotFound::conversation($conversation->requireId());
    }

    /** @return array{0: Conversation, 1: list<Message>} */
    private function applyInTx(Conversation $fresh, TransitionResult $result, DateTimeImmutable $now): array
    {
        if (! $result->changed) {
            return [$fresh, []];
        }
        $fresh = $this->store->update($fresh->withState($result->state, $now));
        $messages = [];
        foreach ($result->messages as $system) {
            $messages[] = $this->store->appendMessage($this->systemMessage($fresh, $system, $now));
        }

        return [$fresh, $messages];
    }

    /** @param list<Message> $messages */
    private function publishChange(Conversation $conversation, ?TransitionResult $result, array $messages): void
    {
        if ($result === null || ! $result->changed || $result->quiet) {
            return;
        }
        $this->events->statusChanged($conversation);
        foreach ($messages as $message) {
            $this->events->messageCreated($conversation, $message);
        }
    }

    /** @param array<string, mixed> $meta */
    private function systemMessage(Conversation $conversation, SystemMessage $system, DateTimeImmutable $now, array $meta = []): Message
    {
        return new Message(
            id: null,
            conversationId: $conversation->requireId(),
            seq: 0,
            author: Author::System,
            channel: Channel::Event,
            audience: $system->audience,
            bodyText: $system->text,
            delivery: Delivery::None,
            meta: $meta + ['key' => $system->key] + ($system->data !== [] ? ['data' => $system->data] : []),
            createdAt: $now,
        );
    }

    private function uniqueRef(): string
    {
        for ($i = 0; $i < 20; $i++) {
            $ref = Ids::ref();
            if (! $this->store->refExists($ref)) {
                return $ref;
            }
        }

        throw new NotAllowed('Could not find a free conversation reference.');
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }
}
