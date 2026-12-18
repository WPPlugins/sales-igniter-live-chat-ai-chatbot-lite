<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Privacy;

use SalesIgniter\LiveChat\Chat\RateLimiter;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;

/**
 * Everything the plugin keeps about a person, found, exported and erased in one place (PLAN §9 "Rights"): the
 * contact and its identities, devices, and conversations with messages, files, reminders and events. The AI usage
 * ledger keeps its cost rows without the conversation link. Used by WordPress's personal-data exporter and eraser (by
 * email address), by "Export data" / "Delete person" on the profile, and by the retention job.
 */
final class PersonalData
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * The contacts behind an email address: the primary address, an email identity, or the WordPress user with that
     * address. Merged contacts are followed to the one they were merged into.
     *
     * @return list<int>
     */
    public function contactsForEmail(string $email): array
    {
        $email = strtolower(trim($email));
        if ($email === '' || ! is_email($email)) {
            return [];
        }
        $db = $this->plugin->db();
        $ids = $db->col('SELECT id FROM ' . $db->table('contacts') . ' WHERE primary_email = %s', $email);
        $ids = array_merge($ids, $db->col('SELECT contact_id FROM ' . $db->table('contact_identities') . " WHERE kind = 'email' AND value = %s", $email));
        $user = get_user_by('email', $email);
        if ($user instanceof \WP_User) {
            $ids = array_merge($ids, $db->col('SELECT contact_id FROM ' . $db->table('contact_identities') . " WHERE kind = 'wp_user' AND value = %s", (string) $user->ID));
        }
        $out = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            // follow merges (a short chain at most)
            for ($i = 0; $i < 5; $i++) {
                $next = (int) $db->var('SELECT merged_into_id FROM ' . $db->table('contacts') . ' WHERE id = %d', $id);
                if ($next <= 0) {
                    break;
                }
                $id = $next;
            }
            if ($id > 0 && $db->var('SELECT id FROM ' . $db->table('contacts') . ' WHERE id = %d', $id) !== null) {
                $out[$id] = $id;
            }
        }

        return array_values($out);
    }

    /** The contact and the ones merged into it. @return list<int> */
    private function family(int $contactId): array
    {
        $db = $this->plugin->db();
        $ids = [$contactId];
        $more = $db->col('SELECT id FROM ' . $db->table('contacts') . ' WHERE merged_into_id = %d', $contactId);
        foreach ($more as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique($ids));
    }

    /** @return list<string> every email address the contact (and the ones merged into it) is known by */
    private function emails(array $contactIds): array
    {
        $db = $this->plugin->db();
        $in = Db::ints($contactIds);
        $emails = $db->col('SELECT primary_email FROM ' . $db->table('contacts') . " WHERE id IN ($in) AND primary_email IS NOT NULL");
        $emails = array_merge($emails, $db->col('SELECT value FROM ' . $db->table('contact_identities') . " WHERE contact_id IN ($in) AND kind = 'email'"));

        return array_values(array_unique(array_filter(array_map(static fn ($e): string => strtolower((string) $e), $emails))));
    }

    /**
     * Everything that identifies one person (a contact and the ones merged into it).
     *
     * @param list<int> $contactIds
     * @return array{contacts: list<int>, devices: list<int>, conversations: list<int>, emails: list<string>}
     */
    private function who(array $contactIds): array
    {
        return [
            'contacts' => $contactIds,
            'devices' => $this->devicesOf($contactIds),
            'conversations' => $this->conversationsOf($contactIds),
            'emails' => $this->emails($contactIds),
        ];
    }

    /** @return list<int> */
    private function conversationsOf(array $contactIds): array
    {
        $db = $this->plugin->db();

        return array_map('intval', $db->col('SELECT id FROM ' . $db->table('conversations') . ' WHERE contact_id IN (' . Db::ints($contactIds) . ')'));
    }

    /** @return list<int> */
    private function devicesOf(array $contactIds): array
    {
        $db = $this->plugin->db();
        $in = Db::ints($contactIds);
        $ids = $db->col('SELECT id FROM ' . $db->table('visitors') . " WHERE contact_id IN ($in)");
        $ids = array_merge($ids, $db->col('SELECT device_id FROM ' . $db->table('device_bindings') . " WHERE contact_id IN ($in)"));

        return array_values(array_unique(array_map('intval', $ids)));
    }

    // ---- export ----------------------------------------------------------------------------------------------------

    /**
     * Everything about one contact in WordPress's exporter shape: a list of
     * `{group_id, group_label, item_id, data: [{name, value}]}`. Private notes are the team's and stay out.
     *
     * @return list<array{group_id: string, group_label: string, item_id: string, data: list<array{name: string, value: string}>}>
     */
    public function export(int $contactId): array
    {
        $db = $this->plugin->db();
        $ids = $this->family($contactId);
        $in = Db::ints($ids);
        $who = $this->who($ids);
        $items = [];
        $item = static function (string $group, string $label, string $id, array $fields) use (&$items): void {
            $data = [];
            foreach ($fields as $name => $value) {
                if ($value !== null && $value !== '') {
                    $data[] = ['name' => (string) $name, 'value' => (string) $value];
                }
            }
            if ($data !== []) {
                $items[] = ['group_id' => $group, 'group_label' => $label, 'item_id' => $id, 'data' => $data];
            }
        };
        $chat = __('Live chat', 'sales-igniter-live-chat-ai-chatbot-lite');

        foreach ($db->rows('SELECT * FROM ' . $db->table('contacts') . " WHERE id IN ($in)") as $c) {
            $item('silc-contact', $chat . ': ' . __('Contact', 'sales-igniter-live-chat-ai-chatbot-lite'), 'silc-contact-' . $c['public_id'], [
                __('Name', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['name'],
                __('Email', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['primary_email'],
                __('Phone', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['phone'],
                __('Company', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['company'],
                __('Country', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['country'],
                __('City', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['city'],
                __('Time zone', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['timezone'],
                __('First seen', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['first_seen_at'] ?? $c['created_at'],
                __('Last seen', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['last_seen_at'],
            ]);
        }
        foreach ($db->rows('SELECT id, kind, value, verified_at FROM ' . $db->table('contact_identities') . " WHERE contact_id IN ($in)") as $r) {
            $item('silc-identities', $chat . ': ' . __('Identities', 'sales-igniter-live-chat-ai-chatbot-lite'), 'silc-identity-' . $r['id'], [
                __('Kind', 'sales-igniter-live-chat-ai-chatbot-lite') => $r['kind'],
                __('Value', 'sales-igniter-live-chat-ai-chatbot-lite') => $r['value'],
                __('Verified', 'sales-igniter-live-chat-ai-chatbot-lite') => $r['verified_at'],
            ]);
        }

        if ($who['devices'] !== []) {
            $din = Db::ints($who['devices']);
            $termsLabels = [
                'chat' => __('Agreed by starting a chat', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'agreed' => __('Agreed', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'withdrawn' => __('Withdrawn', 'sales-igniter-live-chat-ai-chatbot-lite'),
            ];
            foreach ($db->rows('SELECT id, first_seen_at, last_seen_at, device, browser, os, country, region, city, terms, terms_at FROM ' . $db->table('visitors') . " WHERE id IN ($din)") as $v) {
                $item('silc-devices', $chat . ': ' . __('Devices', 'sales-igniter-live-chat-ai-chatbot-lite'), 'silc-device-' . $v['id'], [
                    __('Device', 'sales-igniter-live-chat-ai-chatbot-lite') => trim($v['device'] . ' ' . $v['browser'] . ' ' . $v['os']),
                    __('Location (approximate)', 'sales-igniter-live-chat-ai-chatbot-lite') => trim(implode(', ', array_filter([$v['city'], $v['region'], $v['country']]))),
                    __('First seen', 'sales-igniter-live-chat-ai-chatbot-lite') => $v['first_seen_at'],
                    __('Last seen', 'sales-igniter-live-chat-ai-chatbot-lite') => $v['last_seen_at'],
                    // the chat terms answer and when (2026-10-12)
                    __('Chat terms', 'sales-igniter-live-chat-ai-chatbot-lite') => $v['terms'] !== null ? trim(($termsLabels[(string) $v['terms']] ?? (string) $v['terms']) . ' ' . (string) $v['terms_at']) : '',
                ]);
            }
        }

        foreach ($who['conversations'] as $cid) {
            $c = $db->row('SELECT public_id, ref, subject, created_at, last_message_at FROM ' . $db->table('conversations') . ' WHERE id = %d', $cid);
            if ($c === null) {
                continue;
            }
            $lines = [];
            foreach ($db->rows('SELECT author, channel, body_text, created_at FROM ' . $db->table('messages') . " WHERE conversation_id = %d AND audience = 'public' AND deleted_at IS NULL ORDER BY seq", $cid) as $m) {
                $speaker = $m['author'] === 'contact' ? __('You', 'sales-igniter-live-chat-ai-chatbot-lite') : ($m['author'] === 'system' ? __('Chat', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Team', 'sales-igniter-live-chat-ai-chatbot-lite'));
                $lines[] = $m['created_at'] . ' ' . $speaker . ' (' . $m['channel'] . '): ' . $m['body_text'];
            }
            $files = $db->col('SELECT filename FROM ' . $db->table('attachments') . ' WHERE conversation_id = %d', $cid);
            $item('silc-conversations', $chat . ': ' . __('Conversations', 'sales-igniter-live-chat-ai-chatbot-lite'), 'silc-conversation-' . $c['public_id'], [
                __('Reference', 'sales-igniter-live-chat-ai-chatbot-lite') => '#' . $c['ref'],
                __('Subject', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['subject'],
                __('Started', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['created_at'],
                __('Last message', 'sales-igniter-live-chat-ai-chatbot-lite') => $c['last_message_at'],
                __('Messages', 'sales-igniter-live-chat-ai-chatbot-lite') => implode("\n", $lines),
                __('Files', 'sales-igniter-live-chat-ai-chatbot-lite') => implode(', ', $files),
            ]);
        }

        return (array) apply_filters('silc_privacy_export', $items, $who);
    }

    // ---- erase -----------------------------------------------------------------------------------------------------

    /**
     * Erases a contact and everything about it (the ones merged into it too). Audited without personal data.
     *
     * @return array<string, int> rows removed per table
     */
    public function erase(int $contactId, string $why = 'request'): array
    {
        $db = $this->plugin->db();
        $ids = $this->family($contactId);
        $publicId = (string) $db->var('SELECT public_id FROM ' . $db->table('contacts') . ' WHERE id = %d', $contactId);
        $who = $this->who($ids);
        $in = Db::ints($ids);
        // conversations an add-on looks after itself, in the `silc_privacy_erase` filter below
        $kept = array_map('intval', (array) apply_filters('silc_privacy_kept_conversations', [], $who['conversations']));
        $removed = $this->eraseConversations(array_values(array_diff($who['conversations'], $kept)));

        if ($who['devices'] !== []) {
            $removed = self::add($removed, $this->eraseDevices($who['devices']));
        }
        $removed['device_bindings'] = ($removed['device_bindings'] ?? 0) + $db->query('DELETE FROM ' . $db->table('device_bindings') . " WHERE contact_id IN ($in)");
        $removed['contact_identities'] = $db->query('DELETE FROM ' . $db->table('contact_identities') . " WHERE contact_id IN ($in)");
        $removed = (array) apply_filters('silc_privacy_erase', $removed, $who + ['kept' => $kept]);
        $removed = self::add($removed, (new LeftoverRows($this->plugin))->erase($who));
        $removed['contacts'] = $db->query('DELETE FROM ' . $db->table('contacts') . " WHERE id IN ($in)");

        $this->audit('contact.erase', $contactId, ['why' => $why, 'contact' => $publicId, 'rows' => array_sum($removed)]);
        do_action('silc_contact_erased', $contactId, $publicId);

        return array_filter($removed);
    }

    /**
     * An address that is no contact here: what is left of it. Its messages in other people's conversations lose their
     * text, sender and files.
     *
     * @return array<string, int>
     */
    public function eraseAddress(string $email, string $why = 'request'): array
    {
        $removed = (array) apply_filters('silc_privacy_erase_address', [], $email, $why);
        $leftovers = new LeftoverRows($this->plugin);
        $removed = self::add($removed, $this->redactSender($email, $leftovers->conversationsFor($email)));
        $removed = self::add($removed, $leftovers->erase(['contacts' => [], 'devices' => [], 'conversations' => [], 'emails' => [$email]]));

        return array_filter($removed);
    }

    /**
     * Messages one address sent in these conversations: text, sender and files go, the message stays in its place.
     *
     * @param list<int> $conversations
     * @return array<string, int>
     */
    public function redactSender(string $email, array $conversations): array
    {
        $email = strtolower(trim($email));
        $removed = [];
        $redacted = 0;
        if ($conversations !== []) {
            $db = $this->plugin->db();
            $like = '%' . $db->wpdb->esc_like($email) . '%';
            $rows = $db->rows(
                'SELECT id, meta FROM ' . $db->table('messages') . ' WHERE conversation_id IN (' . Db::ints($conversations) . ") AND author = 'contact' AND LOWER(meta) LIKE %s",
                $like
            );
            foreach ($rows as $row) {
                $meta = Db::fromJson($row['meta']);
                if (strtolower((string) ($meta['from'] ?? '')) !== $email) {
                    continue;
                }
                unset($meta['from'], $meta['from_name'], $meta['attachments']);
                $meta['redacted'] = true;
                foreach ($db->rows('SELECT id, store_key FROM ' . $db->table('attachments') . ' WHERE message_id = %d', (int) $row['id']) as $file) {
                    $path = $this->plugin->attachments()->path($file);
                    if (is_file($path)) {
                        wp_delete_file($path);
                    }
                }
                $removed['attachments'] = ($removed['attachments'] ?? 0) + $db->query('DELETE FROM ' . $db->table('attachments') . ' WHERE message_id = %d', (int) $row['id']);
                $db->update('messages', ['body_text' => __('[Removed at the sender’s request]', 'sales-igniter-live-chat-ai-chatbot-lite'), 'body_html' => null, 'meta' => Db::json($meta)], ['id' => (int) $row['id']]);
                $redacted++;
            }
        }
        $removed['messages_redacted'] = $redacted;

        return $removed;
    }

    /**
     * Erases conversations with their messages, files, reminders and events. The AI usage ledger keeps its cost rows
     * without the link.
     *
     * @param list<int> $conversationIds
     * @return array<string, int>
     */
    public function eraseConversations(array $conversationIds): array
    {
        $removed = [];
        if ($conversationIds === []) {
            return $removed;
        }
        $db = $this->plugin->db();
        foreach (array_chunk($conversationIds, 200) as $chunk) {
            $in = Db::ints($chunk);
            foreach ($db->rows('SELECT id, store_key FROM ' . $db->table('attachments') . " WHERE conversation_id IN ($in)") as $row) {
                $path = $this->plugin->attachments()->path($row);
                if (is_file($path)) {
                    wp_delete_file($path);
                }
            }
            $removed = (array) apply_filters('silc_privacy_erase_conversations', $removed, $chunk);
            $channels = array_map(static fn ($p): string => 'conversation.' . $p, $db->col('SELECT public_id FROM ' . $db->table('conversations') . " WHERE id IN ($in)"));
            $removed = self::add($removed, [
                'attachments' => $db->query('DELETE FROM ' . $db->table('attachments') . " WHERE conversation_id IN ($in)"),
                'messages' => $db->query('DELETE FROM ' . $db->table('messages') . " WHERE conversation_id IN ($in)"),
                'reminders' => $db->query('DELETE FROM ' . $db->table('reminders') . " WHERE conversation_id IN ($in)"),
                'device_bindings' => $db->query('DELETE FROM ' . $db->table('device_bindings') . " WHERE conversation_id IN ($in)"),
                'events' => $channels === [] ? 0 : $db->query('DELETE FROM ' . $db->table('events') . ' WHERE channel IN (' . implode(',', array_fill(0, count($channels), '%s')) . ')', ...$channels),
                'conversations' => $db->query('DELETE FROM ' . $db->table('conversations') . " WHERE id IN ($in)"),
            ]);
            $db->query('UPDATE ' . $db->table('ai_usage') . " SET conversation_id = NULL, message_id = NULL WHERE conversation_id IN ($in)");
        }

        return $removed;
    }

    /**
     * Devices with what hangs off them.
     *
     * @param list<int> $deviceIds
     * @return array<string, int>
     */
    public function eraseDevices(array $deviceIds): array
    {
        $db = $this->plugin->db();
        $removed = [];
        foreach (array_chunk($deviceIds, 500) as $chunk) {
            $in = Db::ints($chunk);
            $removed = (array) apply_filters('silc_privacy_erase_devices', $removed, $chunk);
            $removed = self::add($removed, [
                'device_bindings' => $db->query('DELETE FROM ' . $db->table('device_bindings') . " WHERE device_id IN ($in)"),
                'visitors' => $db->query('DELETE FROM ' . $db->table('visitors') . " WHERE id IN ($in)"),
            ]);
        }

        return $removed;
    }

    /** @param array<string, int> $a @param array<string, int> $b @return array<string, int> */
    public static function add(array $a, array $b): array
    {
        foreach ($b as $k => $n) {
            $a[$k] = ($a[$k] ?? 0) + $n;
        }

        return $a;
    }

    /** @param array<string, mixed> $data */
    public function audit(string $action, int $contactId, array $data): void
    {
        $this->plugin->db()->insert('audit', [
            'user_id' => get_current_user_id() ?: null,
            'action' => $action,
            'object' => 'contact',
            'object_id' => $contactId,
            'data' => $data !== [] ? Db::json($data) : null,
            'ip_hash' => RateLimiter::ipHash(),
            'created_at' => Db::dt($this->plugin->clock()->now()),
        ]);
    }
}
