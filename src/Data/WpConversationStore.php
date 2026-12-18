<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

use DateTimeImmutable;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Audience;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Author;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Channel;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\DeliveredVia;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Delivery;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Status;
use Silc\Vendor\SalesIgniter\ConversationCore\Exception\NotFound;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ConversationStore;

/**
 * The core's ConversationStore on the `silc_conversations` and `silc_messages` tables. Writes only the core's
 * columns; the WordPress-only columns (tags, unread counters, origin URL…) belong to the plugin's own queries.
 *
 * Message numbering: `appendMessage()` bumps `conversations.last_seq` with `LAST_INSERT_ID(last_seq + 1)` inside a
 * transaction. The row lock that UPDATE takes serialises concurrent appends, so seq stays gap-free and unique.
 */
final class WpConversationStore implements ConversationStore
{
    public function __construct(private readonly Db $db, private readonly ?int $siteId = null)
    {
    }

    /**
     * A reader of one website's conversations only (2.0.1, W3): `find`, `forContact` and `forDevice` skip the other
     * websites'. For the widget's lists (`AccessPolicy::visibleConversations`), so a contact who chats on two
     * websites (a signed-in merchant, a WordPress login) never finds the other website's open chat. Never for writes.
     */
    public static function onSite(Db $db, int $siteId): self
    {
        return new self($db, $siteId);
    }

    /** @return array{0: string, 1: list<int>} the site condition and its argument, or nothing */
    private function siteSql(): array
    {
        return $this->siteId !== null ? [' AND site_id = %d', [$this->siteId]] : ['', []];
    }

    public function create(Conversation $conversation): Conversation
    {
        $id = $this->db->insert('conversations', $this->columns($conversation) + [
            'last_seq' => 0,
            // the website the chat started on
            'site_id' => (int) apply_filters('silc_conversation_site_id', \SalesIgniter\LiveChat\Website::HOME, $conversation->originDeviceId),
        ]);

        return $conversation->with(['id' => $id]);
    }

    public function find(int $id): ?Conversation
    {
        [$site, $args] = $this->siteSql();

        return $this->one('SELECT * FROM ' . $this->t() . ' WHERE id = %d' . $site, $id, ...$args);
    }

    public function findForUpdate(int $id): ?Conversation
    {
        return $this->one('SELECT * FROM ' . $this->t() . ' WHERE id = %d FOR UPDATE', $id);
    }

    public function findByPublicId(string $publicId): ?Conversation
    {
        return $this->one('SELECT * FROM ' . $this->t() . ' WHERE public_id = %s', $publicId);
    }

    public function findByRef(string $ref): ?Conversation
    {
        return $this->one('SELECT * FROM ' . $this->t() . ' WHERE ref = %s', $ref);
    }

    public function findByReplyToken(string $prefix, string $hash): ?Conversation
    {
        foreach ($this->db->rows('SELECT * FROM ' . $this->t() . ' WHERE reply_token_prefix = %s', $prefix) as $row) {
            if (is_string($row['reply_token_hash']) && hash_equals($row['reply_token_hash'], $hash)) {
                return self::hydrate($row);
            }
        }

        return null;
    }

    public function findByEmailMessageId(string $messageId): ?Conversation
    {
        $id = $this->db->var('SELECT conversation_id FROM ' . $this->m() . ' WHERE email_message_id = %s ORDER BY id LIMIT 1', $messageId);
        if ($id !== null) {
            return $this->find((int) $id);
        }

        return $this->one('SELECT * FROM ' . $this->t() . ' WHERE email_root_message_id = %s LIMIT 1', $messageId);
    }

    public function refExists(string $ref): bool
    {
        return $this->db->var('SELECT 1 FROM ' . $this->t() . ' WHERE ref = %s', $ref) !== null;
    }

    public function update(Conversation $conversation): Conversation
    {
        $this->db->update('conversations', $this->columns($conversation), ['id' => $conversation->requireId()]);

        return $conversation;
    }

    public function appendMessage(Message $message): Message
    {
        return $this->db->transaction(function () use ($message): Message {
            $at = $message->createdAt ?? new DateTimeImmutable('now');
            $bumped = $this->db->query(
                'UPDATE ' . $this->t() . ' SET last_seq = LAST_INSERT_ID(last_seq + 1), last_message_at = %s WHERE id = %d',
                Db::dt($at),
                $message->conversationId
            );
            if ($bumped < 1) {
                throw NotFound::conversation($message->conversationId); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed as HTML
            }
            $seq = (int) $this->db->var('SELECT LAST_INSERT_ID()');
            $stored = $message->with(['seq' => $seq, 'createdAt' => $at]);
            $id = $this->db->insert('messages', [
                'conversation_id' => $message->conversationId,
                'seq' => $seq,
                'author' => $message->author->value,
                'author_id' => $message->authorId,
                'channel' => $message->channel->value,
                'audience' => $message->audience->value,
                'body_text' => $message->bodyText,
                'body_html' => $message->bodyHtml,
                'meta' => Db::json($message->meta),
                'delivery' => $message->delivery->value,
                'delivered_via' => $message->deliveredVia?->value,
                'read_at' => Db::dt($message->readAt),
                'email_message_id' => $message->emailMessageId,
                'email_in_reply_to' => $message->emailInReplyTo,
                'inbound_id' => $message->inboundId,
                'created_at' => Db::dt($at),
            ]);

            return $stored->with(['id' => $id]);
        });
    }

    public function findMessage(int $id): ?Message
    {
        $row = $this->db->row('SELECT * FROM ' . $this->m() . ' WHERE id = %d', $id);

        return $row === null ? null : self::hydrateMessage($row);
    }

    public function findMessageBySeq(int $conversationId, int $seq): ?Message
    {
        $row = $this->db->row('SELECT * FROM ' . $this->m() . ' WHERE conversation_id = %d AND seq = %d', $conversationId, $seq);

        return $row === null ? null : self::hydrateMessage($row);
    }

    public function messages(int $conversationId, int $afterSeq = 0, int $limit = 500): array
    {
        $rows = $this->db->rows(
            'SELECT * FROM ' . $this->m() . ' WHERE conversation_id = %d AND seq > %d ORDER BY seq ASC LIMIT %d',
            $conversationId,
            $afterSeq,
            max(1, $limit)
        );

        return array_map([self::class, 'hydrateMessage'], $rows);
    }

    public function lastSeq(int $conversationId): int
    {
        return (int) $this->db->var('SELECT last_seq FROM ' . $this->t() . ' WHERE id = %d', $conversationId);
    }

    public function updateMessage(Message $message): Message
    {
        $this->db->update('messages', [
            // the text too: a secret can be masked in place (core MessageScrubber)
            'body_text' => $message->bodyText,
            'body_html' => $message->bodyHtml,
            'audience' => $message->audience->value,
            'meta' => Db::json($message->meta),
            'delivery' => $message->delivery->value,
            'delivered_via' => $message->deliveredVia?->value,
            'read_at' => Db::dt($message->readAt),
            'email_message_id' => $message->emailMessageId,
            'email_in_reply_to' => $message->emailInReplyTo,
            'inbound_id' => $message->inboundId,
        ], ['id' => (int) $message->id]);

        return $message;
    }

    public function setDelivery(int $conversationId, array $seqs, Delivery $delivery, ?DeliveredVia $via = null): void
    {
        if ($seqs === []) {
            return;
        }
        $set = $via === null ? 'delivery = %s' : 'delivery = %s, delivered_via = %s';
        $args = $via === null ? [$delivery->value] : [$delivery->value, $via->value];
        $this->db->query(
            'UPDATE ' . $this->m() . " SET $set WHERE conversation_id = %d AND seq IN (" . Db::ints($seqs) . ')',
            ...[...$args, $conversationId]
        );
    }

    public function dueDigests(DateTimeImmutable $now, int $limit = 50): array
    {
        return $this->many(
            'SELECT * FROM ' . $this->t() . ' WHERE email_due_at IS NOT NULL AND email_due_at <= %s ORDER BY email_due_at ASC, id ASC LIMIT %d',
            Db::dt($now),
            max(1, $limit)
        );
    }

    public function dueTranscripts(DateTimeImmutable $now, int $limit = 50): array
    {
        return $this->many(
            'SELECT * FROM ' . $this->t() . ' WHERE transcript_due_at IS NOT NULL AND transcript_due_at <= %s ORDER BY transcript_due_at ASC, id ASC LIMIT %d',
            Db::dt($now),
            max(1, $limit)
        );
    }

    public function expiredLiveWaits(DateTimeImmutable $now, int $limit = 50): array
    {
        return $this->many(
            'SELECT * FROM ' . $this->t() . " WHERE status = 'open' AND handler = 'unassigned' AND assignee_id IS NULL
               AND live_wait_until IS NOT NULL AND live_wait_until <= %s ORDER BY live_wait_until ASC, id ASC LIMIT %d",
            Db::dt($now),
            max(1, $limit)
        );
    }

    public function dueAiStepIns(DateTimeImmutable $now, int $limit = 50): array
    {
        return $this->many(
            'SELECT * FROM ' . $this->t() . " WHERE status = 'open' AND ai_step_in_at IS NOT NULL AND ai_step_in_at <= %s
               ORDER BY ai_step_in_at ASC, id ASC LIMIT %d",
            Db::dt($now),
            max(1, $limit)
        );
    }

    public function forContact(int $contactId, int $limit = 50): array
    {
        [$site, $args] = $this->siteSql();

        return $this->many(
            'SELECT * FROM ' . $this->t() . ' WHERE contact_id = %d' . $site . ' ORDER BY COALESCE(last_message_at, created_at) DESC, id DESC LIMIT %d',
            $contactId,
            ...[...$args, max(1, $limit)]
        );
    }

    public function forDevice(int $deviceId, int $limit = 50): array
    {
        [$site, $args] = $this->siteSql();

        return $this->many(
            'SELECT * FROM ' . $this->t() . ' WHERE origin_device_id = %d' . $site . ' ORDER BY COALESCE(last_message_at, created_at) DESC, id DESC LIMIT %d',
            $deviceId,
            ...[...$args, max(1, $limit)]
        );
    }

    // ---- rows ------------------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $row */
    public static function hydrate(array $row): Conversation
    {
        return new Conversation(
            id: (int) $row['id'],
            publicId: (string) $row['public_id'],
            contactId: Db::intOrNull($row['contact_id']),
            originDeviceId: Db::intOrNull($row['origin_device_id']),
            status: Status::from((string) $row['status']),
            handler: Handler::from((string) $row['handler']),
            ref: (string) $row['ref'],
            assigneeId: Db::intOrNull($row['assignee_id']),
            aiAgent: $row['ai_agent'] !== null ? (string) $row['ai_agent'] : null,
            subject: $row['subject'] !== null ? (string) $row['subject'] : null,
            replyTokenHash: $row['reply_token_hash'] !== null ? (string) $row['reply_token_hash'] : null,
            replyTokenPrefix: $row['reply_token_prefix'] !== null ? (string) $row['reply_token_prefix'] : null,
            lastChannel: Channel::from((string) $row['last_channel']),
            emailRootMessageId: $row['email_root_message_id'] !== null ? (string) $row['email_root_message_id'] : null,
            contactLastReadSeq: (int) $row['contact_last_read_seq'],
            lastEmailedSeq: (int) $row['last_emailed_seq'],
            emailDueAt: Db::date($row['email_due_at']),
            liveWaitUntil: Db::date($row['live_wait_until']),
            emailOptOut: (bool) (int) $row['email_opt_out'],
            createdAt: Db::date($row['created_at']),
            lastMessageAt: Db::date($row['last_message_at']),
            resolvedAt: Db::date($row['resolved_at']),
            transcriptDueAt: Db::date($row['transcript_due_at'] ?? null),
            aiStepInAt: Db::date($row['ai_step_in_at'] ?? null),
            aiStepInExtended: (bool) (int) ($row['ai_step_in_extended'] ?? 0),
            aiSteppedIn: (bool) (int) ($row['ai_stepped_in'] ?? 0),
        );
    }

    /** @param array<string, mixed> $row */
    public static function hydrateMessage(array $row): Message
    {
        return new Message(
            id: (int) $row['id'],
            conversationId: (int) $row['conversation_id'],
            seq: (int) $row['seq'],
            author: Author::from((string) $row['author']),
            channel: Channel::from((string) $row['channel']),
            audience: Audience::from((string) $row['audience']),
            bodyText: (string) $row['body_text'],
            delivery: Delivery::from((string) $row['delivery']),
            authorId: Db::intOrNull($row['author_id']),
            bodyHtml: $row['body_html'] !== null ? (string) $row['body_html'] : null,
            meta: Db::fromJson($row['meta']),
            deliveredVia: $row['delivered_via'] !== null && $row['delivered_via'] !== '' ? DeliveredVia::from((string) $row['delivered_via']) : null,
            readAt: Db::date($row['read_at']),
            emailMessageId: $row['email_message_id'] !== null ? (string) $row['email_message_id'] : null,
            emailInReplyTo: $row['email_in_reply_to'] !== null ? (string) $row['email_in_reply_to'] : null,
            inboundId: Db::intOrNull($row['inbound_id']),
            createdAt: Db::date($row['created_at']),
        );
    }

    /** @return array<string, mixed> */
    private function columns(Conversation $c): array
    {
        return [
            'public_id' => $c->publicId,
            'contact_id' => $c->contactId,
            'origin_device_id' => $c->originDeviceId,
            'status' => $c->status->value,
            'handler' => $c->handler->value,
            'assignee_id' => $c->assigneeId,
            'ai_agent' => $c->aiAgent,
            'subject' => $c->subject,
            'ref' => $c->ref,
            'reply_token_hash' => $c->replyTokenHash,
            'reply_token_prefix' => $c->replyTokenPrefix,
            'last_channel' => $c->lastChannel->value,
            'email_root_message_id' => $c->emailRootMessageId,
            'contact_last_read_seq' => $c->contactLastReadSeq,
            'last_emailed_seq' => $c->lastEmailedSeq,
            'email_due_at' => Db::dt($c->emailDueAt),
            'live_wait_until' => Db::dt($c->liveWaitUntil),
            'email_opt_out' => $c->emailOptOut ? 1 : 0,
            'created_at' => Db::dt($c->createdAt ?? new DateTimeImmutable('now')),
            'last_message_at' => Db::dt($c->lastMessageAt),
            'resolved_at' => Db::dt($c->resolvedAt),
            'transcript_due_at' => Db::dt($c->transcriptDueAt),
            'ai_step_in_at' => Db::dt($c->aiStepInAt),
            'ai_step_in_extended' => $c->aiStepInExtended ? 1 : 0,
            'ai_stepped_in' => $c->aiSteppedIn ? 1 : 0,
        ];
    }

    private function one(string $sql, mixed ...$args): ?Conversation
    {
        $row = $this->db->row($sql, ...$args);

        return $row === null ? null : self::hydrate($row);
    }

    /** @return list<Conversation> */
    private function many(string $sql, mixed ...$args): array
    {
        return array_map([self::class, 'hydrate'], $this->db->rows($sql, ...$args));
    }

    private function t(): string
    {
        return $this->db->table('conversations');
    }

    private function m(): string
    {
        return $this->db->table('messages');
    }
}
