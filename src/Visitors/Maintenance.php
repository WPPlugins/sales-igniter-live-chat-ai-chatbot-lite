<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Visitors;

use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;

/**
 * The daily clean-up (PLAN §9 retention): anonymous visitors who never chatted go after the configured number of days;
 * conversations (with messages, files and events) N months after their last message, then people with nothing left;
 * files never sent, the audit log and the AI usage ledger after their own. `silc_maintenance` carries the result, so
 * anything else kept with the chat can clean up the same way.
 */
final class Maintenance
{
    private const BATCH = 5000;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** @return array<string, int> rows removed per table */
    public function run(): array
    {
        $settings = $this->plugin->settings();
        $now = $this->plugin->clock()->now();
        $db = $this->plugin->db();
        $v = $db->table('visitors');
        $removed = ['visitors' => 0, 'audit' => 0];

        // anonymous devices: no contact, or a contact with no name, no email and no conversation
        $cutoff = Db::dt($now->modify('-' . $settings->int('retention.anonymous_days') . ' days'));
        $gone = $db->col(
            "SELECT v.id FROM $v v LEFT JOIN " . $db->table('contacts') . ' k ON k.id = v.contact_id
              WHERE v.last_seen_at < %s
                AND (v.contact_id IS NULL OR (k.name IS NULL AND k.primary_email IS NULL
                     AND NOT EXISTS (SELECT 1 FROM ' . $db->table('conversations') . ' c WHERE c.contact_id = k.id OR c.origin_device_id = v.id)))
              LIMIT ' . self::BATCH,
            $cutoff
        );
        if ($gone !== []) {
            /** @var array<string, int> $removed */
            $removed = (array) apply_filters('silc_forget_visitors', $removed, $gone);
            $db->query('DELETE FROM ' . $db->table('device_bindings') . ' WHERE device_id IN (' . Db::ints($gone) . ')');
            $removed['visitors'] += $db->query("DELETE FROM $v WHERE id IN (" . Db::ints($gone) . ')');
        }

        $cutoff = Db::dt($now->modify('-' . $settings->int('retention.audit_days') . ' days'));
        $removed['audit'] += $db->query('DELETE FROM ' . $db->table('audit') . ' WHERE created_at < %s LIMIT ' . self::BATCH, $cutoff);

        // conversations N months after their last message, with messages, files and events (PLAN §9)
        $privacy = $this->plugin->personalData();
        $cutoff = Db::dt($now->modify('-' . $settings->int('retention.conversations_months') . ' months'));
        $old = array_map('intval', $db->col(
            'SELECT id FROM ' . $db->table('conversations') . " WHERE kind = 'chat' AND COALESCE(last_message_at, created_at) < %s LIMIT 500",
            $cutoff
        ));
        foreach ($privacy->eraseConversations($old) as $table => $n) {
            $removed[$table] = ($removed[$table] ?? 0) + $n;
        }
        // people with nothing left: no conversation, not seen since the same cut-off
        $people = array_map('intval', $db->col(
            'SELECT k.id FROM ' . $db->table('contacts') . ' k WHERE k.merged_into_id IS NULL AND COALESCE(k.last_seen_at, k.created_at) < %s
               AND NOT EXISTS (SELECT 1 FROM ' . $db->table('conversations') . ' c WHERE c.contact_id = k.id)'
               . (string) apply_filters('silc_retention_people_sql', '') . ' LIMIT 200',
            $cutoff
        ));
        foreach ($people as $id) {
            $privacy->erase($id, 'retention');
            $removed['contacts'] = ($removed['contacts'] ?? 0) + 1;
        }

        // files uploaded but never sent, a day on
        $stale = $db->rows('SELECT id, store_key FROM ' . $db->table('attachments') . ' WHERE message_id IS NULL AND created_at < %s LIMIT 500', Db::dt($now->modify('-1 day')));
        foreach ($stale as $row) {
            $path = $this->plugin->attachments()->path($row);
            if (is_file($path)) {
                wp_delete_file($path);
            }
        }
        $removed['attachments'] = ($removed['attachments'] ?? 0) + ($stale === [] ? 0 : $db->query('DELETE FROM ' . $db->table('attachments') . ' WHERE id IN (' . Db::ints(array_column($stale, 'id')) . ')'));

        // the AI usage ledger after its months
        $cutoff = Db::dt($now->modify('-' . $settings->int('retention.ai_usage_months') . ' months'));
        $removed['ai_usage'] = $db->query('DELETE FROM ' . $db->table('ai_usage') . ' WHERE created_at < %s LIMIT ' . self::BATCH, $cutoff);

        /** @var array<string, int> $removed */
        $removed = (array) apply_filters('silc_maintenance', $removed, $now);

        return $removed;
    }
}
