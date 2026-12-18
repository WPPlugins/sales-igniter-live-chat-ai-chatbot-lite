<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Privacy;

use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Install\Schema;
use SalesIgniter\LiveChat\Plugin;

/**
 * One person's rows in `silc_` tables this copy doesn't manage: stored rows it never reads, but a request to erase a
 * person has to reach. The tables aren't known here, so it goes by column names. With every table managed there is
 * nothing to do.
 */
final class LeftoverRows
{
    /** Column => the list in `$who` it is matched against. */
    private const COLUMNS = [
        'contact_id' => 'contacts',
        'visitor_id' => 'devices',
        'device_id' => 'devices',
        'conversation_id' => 'conversations',
        'thread_id' => 'conversations',
        'email' => 'emails',
        'from_email' => 'emails',
        'to_email' => 'emails',
    ];

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * @param array{contacts: list<int>, devices: list<int>, conversations: list<int>, emails: list<string>} $who
     * @return array<string, int> rows removed per table
     */
    public function erase(array $who): array
    {
        $db = $this->plugin->db();
        $tables = $this->tables();
        $removed = [];
        foreach ($tables as $table => $columns) {
            [$where, $args] = $this->where($columns, $who);
            if ($where === '') {
                continue;
            }
            $full = $db->table($table);
            if (isset($columns['raw_key'])) {
                foreach ($db->col("SELECT raw_key FROM $full WHERE $where AND raw_key IS NOT NULL", ...$args) as $key) {
                    $this->deleteFile((string) $key);
                }
            }
            // rows that hang off these ones: `sessions` rows are what a `session_id` column points at
            $child = rtrim($table, 's') . '_id';
            if (isset($columns['id'])) {
                $ids = array_map('intval', $db->col("SELECT id FROM $full WHERE $where", ...$args));
                foreach ($tables as $other => $otherColumns) {
                    if ($ids !== [] && isset($otherColumns[$child])) {
                        $removed[$other] = ($removed[$other] ?? 0) + $db->query('DELETE FROM ' . $db->table($other) . " WHERE $child IN (" . Db::ints($ids) . ')');
                    }
                }
            }
            $removed[$table] = ($removed[$table] ?? 0) + $db->query("DELETE FROM $full WHERE $where", ...$args);
        }

        return array_filter($removed);
    }

    /**
     * Conversations one address is listed on.
     *
     * @return list<int>
     */
    public function conversationsFor(string $email): array
    {
        $db = $this->plugin->db();
        $found = [];
        foreach ($this->tables() as $table => $columns) {
            if (isset($columns['email'], $columns['conversation_id'])) {
                $found = array_merge($found, $db->col('SELECT conversation_id FROM ' . $db->table($table) . ' WHERE email = %s', strtolower(trim($email))));
            }
        }

        return array_values(array_unique(array_map('intval', $found)));
    }

    /**
     * The tables nothing here manages, with their columns.
     *
     * @return array<string, array<string, true>>
     */
    private function tables(): array
    {
        $db = $this->plugin->db();
        $out = [];
        foreach (array_diff(Schema::stored(), Schema::tables()) as $table) {
            $columns = $db->col('SHOW COLUMNS FROM ' . $db->table($table));
            $out[$table] = array_fill_keys(array_map('strval', $columns), true);
        }

        return $out;
    }

    /**
     * @param array<string, true> $columns
     * @param array{contacts: list<int>, devices: list<int>, conversations: list<int>, emails: list<string>} $who
     * @return array{0: string, 1: list<string>}
     */
    private function where(array $columns, array $who): array
    {
        $or = [];
        $args = [];
        foreach (self::COLUMNS as $column => $list) {
            if (! isset($columns[$column]) || $who[$list] === []) {
                continue;
            }
            if ($list === 'emails') {
                $or[] = "$column IN (" . implode(',', array_fill(0, count($who[$list]), '%s')) . ')';
                array_push($args, ...$who[$list]);
            } elseif ($column === 'thread_id') {
                $or[] = "(thread_kind = 'c' AND thread_id IN (" . Db::ints($who[$list]) . '))';
            } else {
                $or[] = "$column IN (" . Db::ints($who[$list]) . ')';
            }
        }

        return [implode(' OR ', $or), $args];
    }

    /** A stored file a removed row points at, inside the plugin's private folder and nowhere else. */
    private function deleteFile(string $key): void
    {
        if (preg_match('#^[a-z]+(/[0-9]+)*/[0-9a-f]+\.[a-z]+$#', $key) !== 1) {
            return;
        }
        $path = $this->plugin->attachments()->dir() . '/' . $key;
        if (is_file($path)) {
            wp_delete_file($path);
        }
    }
}
