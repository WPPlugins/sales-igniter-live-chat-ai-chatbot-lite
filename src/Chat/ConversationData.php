<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use SalesIgniter\LiveChat\Data\Db;
use Silc\Vendor\SalesIgniter\ConversationCore\Realtime\Events;

/**
 * The WordPress-only columns of `silc_conversations` (origin page, operator read marker, unread counter, tags,
 * snooze) and the small reads the widget and inbox need around the core.
 */
final class ConversationData
{
    public function __construct(private readonly Db $db)
    {
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function extras(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->rows(
            'SELECT id, operator_last_read_seq, unread_operator, origin_url, tags, snoozed_until, priority, last_seq, callback_at, callback_when, callback_phone FROM ' . $this->t() . ' WHERE id IN (' . Db::ints($ids) . ')'
        ) as $row) {
            $out[(int) $row['id']] = $row;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function extra(int $id): array
    {
        return $this->extras([$id])[$id] ?? [];
    }

    public function setOrigin(int $id, string $url): void
    {
        $this->db->query('UPDATE ' . $this->t() . ' SET origin_url = %s WHERE id = %d AND origin_url IS NULL', mb_substr($url, 0, 2000), $id);
    }

    /** An operator read up to a message: the visitor sees "Seen", and the unread counter clears. */
    public function operatorRead(int $id, int $seq): void
    {
        $this->db->query(
            'UPDATE ' . $this->t() . ' SET operator_last_read_seq = GREATEST(operator_last_read_seq, LEAST(%d, last_seq)), unread_operator = 0 WHERE id = %d',
            $seq,
            $id
        );
        $this->stampSeen($id, $seq);
    }

    /**
     * Read receipts: the first time the team saw each message of the visitor ("Seen 2:15 PM" under it). Uses the
     * message's own `read_at` (for the visitor's messages it is the team's first view; for the team's, the
     * visitor's). Nothing is recorded while `receipts.enabled` is off.
     */
    private function stampSeen(int $id, int $seq): void
    {
        if (! \SalesIgniter\LiveChat\Plugin::instance()->settings()->bool('receipts.enabled')) {
            return;
        }
        $this->db->query(
            'UPDATE ' . $this->m() . " SET read_at = %s WHERE conversation_id = %d AND author = 'contact' AND audience = 'public' AND seq <= %d AND read_at IS NULL AND deleted_at IS NULL",
            gmdate('Y-m-d H:i:s'),
            $id,
            $seq
        );
    }

    /** A new public message from the contact: one more unread for the operators. */
    public function bumpUnread(string $publicId): void
    {
        $this->db->query('UPDATE ' . $this->t() . ' SET unread_operator = unread_operator + 1 WHERE public_id = %s', $publicId);
    }

    /** Replies the visitor has not read yet (public operator, AI and system messages after their read marker). */
    public function unreadForVisitor(int $id, int $readSeq): int
    {
        return (int) $this->db->var(
            'SELECT COUNT(*) FROM ' . $this->m() . " WHERE conversation_id = %d AND seq > %d AND audience = 'public' AND author IN ('operator','ai')",
            $id,
            $readSeq
        );
    }

    /** The newest public message's text, shortened, for list previews. */
    public function preview(int $id): ?string
    {
        $text = $this->db->var(
            'SELECT body_text FROM ' . $this->m() . " WHERE conversation_id = %d AND audience = 'public' AND author <> 'system' ORDER BY seq DESC LIMIT 1",
            $id
        );

        return $text === null ? null : self::excerpt($text);
    }

    public static function excerpt(string $text, int $length = 120): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
    }

    /**
     * Keeps the counters in step with core events (posted from REST, the email poller or the AI alike).
     *
     * @param array<array-key, mixed> $payload
     */
    public function onEvent(string $channel, string $event, array $payload): void
    {
        if ($event !== 'message.created' || ! str_starts_with($channel, 'conversation.')) {
            return;
        }
        if (($payload['author'] ?? null) === 'contact' && ($payload['audience'] ?? null) === 'public') {
            $this->bumpUnread(substr($channel, strlen('conversation.')));
        }
    }

    public static function channelFor(string $publicId): string
    {
        return Events::conversationChannel($publicId);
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
