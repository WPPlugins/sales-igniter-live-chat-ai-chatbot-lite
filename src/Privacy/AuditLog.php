<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Privacy;

use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Chat\RateLimiter;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;

/**
 * The audit log (`silc_audit`, PLAN §5.4): who exported or deleted a person or a conversation, merged or blocked someone, or changed rules, and when a visitor agreed to or withdrew from the chat
 * terms. Rows hold ids, never personal data. Read by people who
 * manage settings (`GET /audit`, Settings → Audit log; QA LC-QA-26).
 */
final class AuditLog
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** @return array<string, string> action => what it reads as */
    public static function labels(): array
    {
        return (array) apply_filters('silc_audit_labels', [
            'contact.export' => __('Exported a person’s data', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'contact.erase' => __('Deleted a person', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'contact.edit' => __('Edited a person', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'contact.merge' => __('Merged two people', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'contact.block' => __('Blocked a person', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'contact.unblock' => __('Unblocked a person', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'conversation.delete' => __('Deleted a conversation', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'operator.update' => __('Changed an operator', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'kb.source' => __('Changed what the AI may read', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'terms.agree' => __('A visitor agreed to the chat terms', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'terms.withdraw' => __('A visitor withdrew from the chat terms', 'sales-igniter-live-chat-ai-chatbot-lite'),
        ]);
    }

    /** @param array<string, mixed> $data ids and counts only, never personal data */
    public function write(string $action, string $object, int $objectId, array $data = []): void
    {
        $this->plugin->db()->insert('audit', [
            'user_id' => get_current_user_id() ?: null,
            'action' => $action,
            'object' => $object,
            'object_id' => $objectId,
            'data' => $data !== [] ? Db::json($data) : null,
            'ip_hash' => RateLimiter::ipHash(),
            'created_at' => Db::dt($this->plugin->clock()->now()),
        ]);
    }

    /**
     * Newest first, `$limit` rows older than row `$before` (0: from the newest).
     *
     * @return array{entries: list<array<string, mixed>>, more: bool}
     */
    public function read(int $limit = 50, int $before = 0): array
    {
        $db = $this->plugin->db();
        $limit = max(1, min(200, $limit));
        $table = $db->table('audit');
        $rows = $before > 0
            ? $db->rows("SELECT id, user_id, action, object, object_id, data, created_at FROM $table WHERE id < %d ORDER BY id DESC LIMIT %d", $before, $limit + 1)
            : $db->rows("SELECT id, user_id, action, object, object_id, data, created_at FROM $table ORDER BY id DESC LIMIT %d", $limit + 1);
        $more = count($rows) > $limit;
        $labels = self::labels();
        $contacts = $db->table('contacts');
        $entries = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $userId = $row['user_id'] !== null ? (int) $row['user_id'] : null;
            $user = $userId !== null ? get_userdata($userId) : false;
            $data = Db::fromJson($row['data']);
            $link = null;
            if ($row['object'] === 'contact' && $row['object_id'] !== null) {
                $publicId = $db->var("SELECT public_id FROM $contacts WHERE id = %d", (int) $row['object_id']);
                $link = $publicId !== null ? '#/contacts/' . $publicId : null;
            }
            $entries[] = [
                'id' => (int) $row['id'],
                'at' => Present::time(Db::date($row['created_at'])),
                'action' => (string) $row['action'],
                'label' => $labels[(string) $row['action']] ?? (string) $row['action'],
                'user' => [
                    'id' => $userId,
                    'name' => $user instanceof \WP_User ? $user->display_name : ($userId === null ? (str_starts_with((string) $row['action'], 'terms.') ? __('The visitor', 'sales-igniter-live-chat-ai-chatbot-lite') : __('WordPress (no one logged in)', 'sales-igniter-live-chat-ai-chatbot-lite')) : __('A deleted user', 'sales-igniter-live-chat-ai-chatbot-lite')),
                ],
                'object' => $row['object'] !== null ? (string) $row['object'] : null,
                'objectId' => $row['object_id'] !== null ? (int) $row['object_id'] : null,
                'link' => $link,
                'details' => self::details($data),
            ];
        }

        return ['entries' => $entries, 'more' => $more];
    }

    /** @param array<array-key, mixed> $data */
    private static function details(array $data): string
    {
        $parts = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_map('strval', array_filter($value, 'is_scalar')));
            } elseif (is_bool($value)) {
                $value = $value ? 'yes' : 'no';
            }
            if (is_scalar($value) && (string) $value !== '') {
                $parts[] = $key . ': ' . $value;
            }
        }

        return mb_substr(implode(' · ', $parts), 0, 300);
    }
}
