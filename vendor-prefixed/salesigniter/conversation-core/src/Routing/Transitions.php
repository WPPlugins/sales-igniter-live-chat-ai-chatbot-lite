<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Routing;

use DateTimeImmutable;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Audience;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ConversationState;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Status;

/**
 * The conversation state machine (CORE-SPEC §4.2) as pure functions: each takes the current state and returns the
 * new state plus the system messages to append. No storage, no clock reads (the caller passes `now`).
 */
final class Transitions
{
    public function __construct(
        private readonly Texts $texts = new Texts(),
        private readonly int $liveWaitMinutes = 5,
        private readonly int $aiStepInSeconds = 0,
        private readonly bool $aiStepInAfterReply = false,
    ) {
    }

    /** Seconds before the AI steps in for a silent person (0 = off). */
    public function aiStepInSeconds(): int
    {
        return max(0, $this->aiStepInSeconds);
    }

    /** The first state of a new conversation, as routing decided (AI, a person, or nobody yet). */
    public function start(Handler $handler, ?int $assigneeId = null): ConversationState
    {
        return ConversationState::open($handler, $assigneeId);
    }

    /**
     * The contact asked for a person. An operator is available: wait live for `live_wait_minutes`. Nobody is: no
     * live wait, and the contact is told where the reply comes (signal `nobody_available`): by email only when
     * `$canEmail`, otherwise in the chat, so nobody is promised an email that can't be sent.
     */
    public function askForPerson(ConversationState $state, bool $operatorAvailable, DateTimeImmutable $now, bool $canEmail = true): TransitionResult
    {
        if ($state->isHumanHandled()) {
            return TransitionResult::unchanged($state);
        }
        if ($state->isOpen() && $state->handler === Handler::Unassigned
            && ($state->liveWaitUntil !== null || ! $operatorAvailable)) {
            return TransitionResult::unchanged($state);
        }

        if ($operatorAvailable) {
            $next = new ConversationState(Status::Open, Handler::Unassigned, null, $now->modify('+' . $this->liveWaitMinutes . ' minutes'));

            return new TransitionResult($next, true, [$this->message('asked_for_person')]);
        }

        $next = new ConversationState(Status::Open, Handler::Unassigned);

        return new TransitionResult(
            $next,
            true,
            [$this->message('asked_for_person'), $this->message($canEmail ? 'nobody_available' : 'nobody_available_no_email')],
            [TransitionResult::SIGNAL_NOBODY_AVAILABLE],
        );
    }

    /**
     * An operator takes over or replies: open + human with that operator, from any state. Any AI step-in ends: the
     * assignee's own first reply clears an armed deadline quietly, and after the AI stepped in it says they joined.
     */
    public function takeOver(ConversationState $state, int $operatorId, string $operatorName): TransitionResult
    {
        if ($state->isHumanHandled() && $state->assigneeId === $operatorId) {
            if ($state->aiSteppedIn) {
                return new TransitionResult($state->withoutAiStepIn(), true, [$this->message('joined', ['name' => $operatorName])]);
            }

            return $state->hasAiStepIn() ? TransitionResult::quiet($state->withoutAiStepIn()) : TransitionResult::unchanged($state);
        }

        $next = new ConversationState(Status::Open, Handler::Human, $operatorId);

        return new TransitionResult($next, true, [$this->message('joined', ['name' => $operatorName])]);
    }

    /**
     * Assign to an operator without them replying yet (an internal line), or unassign with a null operator. An AI
     * step-in carries over: the AI keeps helping (or stepping in on time) until someone replies.
     */
    public function assign(ConversationState $state, ?int $operatorId, string $operatorName = ''): TransitionResult
    {
        if ($operatorId === null) {
            if ($state->handler !== Handler::Human) {
                return TransitionResult::unchanged($state);
            }
            $next = $state->with(['handler' => Handler::Unassigned, 'assigneeId' => null, 'liveWaitUntil' => null]);

            return new TransitionResult($next, true, [$this->message('unassigned', [], Audience::Internal)]);
        }
        if ($state->handler === Handler::Human && $state->assigneeId === $operatorId) {
            return TransitionResult::unchanged($state);
        }
        $status = $state->isResolved() ? Status::Open : $state->status;
        $next = $state->with(['status' => $status, 'handler' => Handler::Human, 'assigneeId' => $operatorId, 'liveWaitUntil' => null]);

        return new TransitionResult($next, true, [$this->message('assigned', ['name' => $operatorName], Audience::Internal)]);
    }

    /**
     * Hand the conversation (back) to the AI. The note, if any, is for the AI only (agent audience). Allowed from
     * any state that isn't already open + AI; a resolved conversation reopens.
     */
    public function handBack(ConversationState $state, ?string $note = null, string $operatorName = ''): TransitionResult
    {
        if ($state->isAiHandled()) {
            return TransitionResult::unchanged($state);
        }

        $messages = [$this->message('assistant_back')];
        if ($note !== null && trim($note) !== '') {
            $messages[] = $this->message('handback_note', ['name' => $operatorName, 'note' => trim($note)], Audience::Agent);
        }

        return new TransitionResult(new ConversationState(Status::Open, Handler::Ai), true, $messages);
    }

    /**
     * The live wait ran out with nobody joined (tick). The handler stays unassigned; the reply goes by email when
     * `$canEmail` (continuity), otherwise in the chat, and the platform alerts the team or opens a ticket (signal
     * `escalate`). When the AI stepped in, it already told the contact a person still replies: the line is for the
     * team only.
     */
    public function liveWaitExpired(ConversationState $state, DateTimeImmutable $now, bool $canEmail = true): TransitionResult
    {
        if (! $state->isOpen() || $state->handler !== Handler::Unassigned
            || $state->liveWaitUntil === null || $state->liveWaitUntil > $now) {
            return TransitionResult::unchanged($state);
        }

        return new TransitionResult(
            $state->with(['liveWaitUntil' => null]),
            true,
            [$this->message($canEmail ? 'live_wait_expired' : 'live_wait_expired_no_email', [], $state->aiSteppedIn ? Audience::Internal : Audience::Public)],
            [TransitionResult::SIGNAL_ESCALATE],
        );
    }

    /**
     * An email arrived in the conversation. Resolved or pending reopens (handler unchanged). When the AI does not
     * answer email, an AI-handled conversation becomes unassigned so a person sees it.
     */
    public function inboundEmail(ConversationState $state, bool $aiAnswersEmail): TransitionResult
    {
        $next = $state->with(['status' => Status::Open]);
        if ($next->handler === Handler::Ai && ! $aiAnswersEmail) {
            $next = $next->with(['handler' => Handler::Unassigned, 'assigneeId' => null]);
        }
        if ($next->aiSteppedIn && ! $aiAnswersEmail) {
            $next = $next->withoutAiStepIn(); // the AI stepped in for the chat, not for email
        }

        return $next->equals($state) ? TransitionResult::unchanged($state) : new TransitionResult($next, true);
    }

    /**
     * The contact wrote in chat. A resolved conversation reopens with the handler routing chose; a pending
     * (snoozed) one simply reopens.
     */
    public function contactMessage(ConversationState $state, Handler $reopenAs = Handler::Ai, ?int $assigneeId = null): TransitionResult
    {
        if ($state->status === Status::Pending) {
            return new TransitionResult($state->with(['status' => Status::Open]), true);
        }
        if ($state->status !== Status::Resolved) {
            return TransitionResult::unchanged($state);
        }

        return new TransitionResult(ConversationState::open($reopenAs, $assigneeId), true);
    }

    public function resolve(ConversationState $state): TransitionResult
    {
        if ($state->isResolved()) {
            return TransitionResult::unchanged($state);
        }

        return new TransitionResult(
            new ConversationState(Status::Resolved, $state->handler, $state->assigneeId),
            true,
            [$this->message('closed')],
        );
    }

    /** Snooze: waiting on the contact (pending). The next contact message reopens it. */
    public function snooze(ConversationState $state): TransitionResult
    {
        if ($state->status !== Status::Open) {
            return TransitionResult::unchanged($state);
        }

        return new TransitionResult($state->withoutAiStepIn()->with(['status' => Status::Pending, 'liveWaitUntil' => null]), true, [$this->message('snoozed', [], Audience::Internal)]);
    }

    /** Reopen a resolved or pending conversation by hand, keeping who handles it. */
    public function reopen(ConversationState $state): TransitionResult
    {
        if ($state->isOpen()) {
            return TransitionResult::unchanged($state);
        }

        return new TransitionResult($state->with(['status' => Status::Open]), true);
    }

    // ---- the AI step-in (0.3) ---------------------------------------------------------------------------------

    /**
     * A person is awaited: start the step-in clock (quiet), when the step-in is on and the conversation is open, not
     * the AI's, not already armed and the AI isn't helping already (once per waiting stretch; the clock counts from
     * the first unanswered message). After an operator has replied it arms only with `afterReply`, unless the contact
     * asked for a person (`askForPerson` set the live wait). It never fires after the live wait ends: the deadline
     * is clamped to it. The platform decides whether the AI may step in at all (on, a key, budget, its rules).
     */
    public function armAiStepIn(ConversationState $state, DateTimeImmutable $now, bool $operatorReplied = false): TransitionResult
    {
        if ($this->aiStepInSeconds() === 0 || ! $state->isOpen() || $state->handler === Handler::Ai
            || $state->aiSteppedIn || $state->aiStepInAt !== null) {
            return TransitionResult::unchanged($state);
        }
        if ($operatorReplied && ! $this->askedForPerson($state) && ! $this->aiStepInAfterReply) {
            return TransitionResult::unchanged($state);
        }
        $at = $now->modify('+' . $this->aiStepInSeconds() . ' seconds');
        if ($state->liveWaitUntil !== null && $state->liveWaitUntil < $at) {
            $at = $state->liveWaitUntil;
        }

        return TransitionResult::quiet($state->with(['aiStepInAt' => $at, 'aiStepInExtended' => false]));
    }

    /**
     * The step-in deadline passed with nobody replying. An operator typing a reply gets the same time once more
     * (quiet); otherwise the AI steps in: it may answer (TurnGuard) while the handler and assignee stay, and a line
     * says so (`{name} is busy right now…`, or the team's version; for a contact who asked for a person an internal
     * line, since the AI says it itself). Signal `ai_stepped_in`. Not due, or already stepped in: unchanged.
     */
    public function aiStepIn(ConversationState $state, DateTimeImmutable $now, bool $operatorTyping = false, string $operatorName = ''): TransitionResult
    {
        if (! $state->aiStepInDue($now)) {
            return TransitionResult::unchanged($state);
        }
        if ($operatorTyping && ! $state->aiStepInExtended) {
            return TransitionResult::quiet($state->with([
                'aiStepInAt' => $now->modify('+' . max(1, $this->aiStepInSeconds()) . ' seconds'),
                'aiStepInExtended' => true,
            ]));
        }
        $next = $state->with(['aiStepInAt' => null, 'aiStepInExtended' => false, 'aiSteppedIn' => true]);
        $name = trim($operatorName);
        $message = match (true) {
            $this->askedForPerson($state) => $this->message('ai_step_in_waiting', [], Audience::Internal),
            $name !== '' => $this->message('ai_step_in', ['name' => $name]),
            default => $this->message('ai_step_in_team'),
        };

        return new TransitionResult($next, true, [$message], [TransitionResult::SIGNAL_AI_STEPPED_IN]);
    }

    /**
     * The AI can't step in or go on (switched off, no key, budget reached, a rule says no): the deadline is dropped
     * and the AI stops helping. Quiet; the live wait and email continuity carry on as without the step-in.
     */
    public function cancelAiStepIn(ConversationState $state): TransitionResult
    {
        return $state->hasAiStepIn() ? TransitionResult::quiet($state->withoutAiStepIn()) : TransitionResult::unchanged($state);
    }

    /** The contact asked for a person and is waiting live (the AI hand-over or "Talk to a person"). */
    public function askedForPerson(ConversationState $state): bool
    {
        return $state->isOpen() && $state->handler === Handler::Unassigned && $state->liveWaitUntil !== null;
    }

    /** @param array<string, scalar|null> $data */
    private function message(string $key, array $data = [], Audience $audience = Audience::Public): SystemMessage
    {
        return new SystemMessage($key, $this->texts->get($key, $data), $audience, $data);
    }
}
