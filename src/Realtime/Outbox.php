<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Realtime;

use DateTimeImmutable;
use SalesIgniter\LiveChat\Data\Db;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\RealtimePublisher;

/**
 * The realtime outbox (PLAN §5.2). Every core event (ids, sequence numbers and states, never message text) is written
 * to `silc_events` with an auto-increment cursor; clients catch up from their last cursor with `GET /events`.
 * The newest id is also kept in the autoloaded option `silc_event_cursor`, so an idle poll needs no query.
 *
 * Typing previews are never stored here: a typing event keeps only who is typing (polling operators get the text from
 * `TypingPreviews`, kept a few seconds).
 * Every event also fires the `silc_event` action.
 */
final class Outbox implements RealtimePublisher
{
    public const CURSOR_OPTION = 'silc_event_cursor';

    /** Events are pointers for catching up; an hour is plenty. */
    public const KEEP_SECONDS = 3600;

    public function __construct(private readonly Db $db)
    {
    }

    public function publish(string $channel, string $event, array $payload): void
    {
        // a typing preview (what the visitor is writing, PLAN §6) is never stored in the outbox: the text goes to the
        // socket server (the relay listens to silc_event), and polling operators read it from TypingPreviews
        $stored = $payload;
        if ($event === 'typing') {
            unset($stored['preview']);
        }
        $id = $this->db->insert('events', [
            'channel' => substr($channel, 0, 191),
            'type' => substr($event, 0, 64),
            'payload' => Db::json($stored),
            'created_at' => Db::dt(new DateTimeImmutable('now')),
        ]);
        $this->advanceCursor($id);
        do_action('silc_event', $channel, $event, $payload, $id);
    }

    /** The newest event id (from the autoloaded option; no query when nothing changed). */
    public static function cursor(): int
    {
        return (int) get_option(self::CURSOR_OPTION, 0);
    }

    /**
     * Events after a cursor on the given channels, oldest first.
     *
     * @param list<string> $channels
     * @return list<array{id: int, channel: string, type: string, payload: array<array-key, mixed>}>
     */
    public function since(int $cursor, array $channels, int $limit = 200): array
    {
        if ($channels === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($channels), '%s'));
        $rows = $this->db->rows(
            'SELECT id, channel, type, payload FROM ' . $this->db->table('events') . " WHERE id > %d AND channel IN ($placeholders) ORDER BY id ASC LIMIT %d",
            $cursor,
            ...[...$channels, max(1, $limit)]
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'channel' => (string) $r['channel'],
            'type' => (string) $r['type'],
            'payload' => Db::fromJson($r['payload']),
        ], $rows);
    }

    public function prune(?DateTimeImmutable $now = null): int
    {
        $before = ($now ?? new DateTimeImmutable('now'))->modify('-' . self::KEEP_SECONDS . ' seconds');

        return $this->db->query('DELETE FROM ' . $this->db->table('events') . ' WHERE created_at < %s', Db::dt($before));
    }

    /**
     * Moves the cursor option forward only (two processes publishing at once must never move it back), then drops
     * the cached copy so the next read in any process sees it.
     */
    private function advanceCursor(int $id): void
    {
        global $wpdb;
        if (get_option(self::CURSOR_OPTION, null) === null) {
            add_option(self::CURSOR_OPTION, (string) $id, '', true);
        }
        $this->db->query(
            "UPDATE {$wpdb->options} SET option_value = GREATEST(CAST(option_value AS UNSIGNED), %d) WHERE option_name = %s",
            $id,
            self::CURSOR_OPTION
        );
        wp_cache_delete(self::CURSOR_OPTION, 'options');
        wp_cache_delete('alloptions', 'options');
    }
}
