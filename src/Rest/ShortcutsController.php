<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Data\Db;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Saved replies (`silc_shortcuts`): shared ones (no owner; managers edit them) and each operator's own. Typing `!`
 * in the composer searches them by bang word and title.
 */
final class ShortcutsController extends Controller
{
    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/shortcuts', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'index'], 'permission_callback' => [$this, 'canAnswer']],
            ['methods' => WP_REST_Server::CREATABLE, 'callback' => [$this, 'create'], 'permission_callback' => [$this, 'canAnswer']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/shortcuts/(?P<id>\d+)', [
            ['methods' => 'PUT, PATCH', 'callback' => [$this, 'update'], 'permission_callback' => [$this, 'canAnswer']],
            ['methods' => WP_REST_Server::DELETABLE, 'callback' => [$this, 'delete'], 'permission_callback' => [$this, 'canAnswer']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/shortcuts/(?P<id>\d+)/used', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'used'],
            'permission_callback' => [$this, 'canAnswer'],
        ]);
    }

    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $db = $this->plugin->db();
        $q = trim((string) ($request->get_param('q') ?? ''));
        $sql = 'SELECT * FROM ' . $db->table('shortcuts') . ' WHERE (owner_user_id IS NULL OR owner_user_id = %d)';
        $args = [get_current_user_id()];
        if ($q !== '') {
            $like = '%' . $db->wpdb->esc_like(ltrim($q, '!')) . '%';
            $sql .= ' AND (bang LIKE %s OR title LIKE %s OR body LIKE %s)';
            array_push($args, $like, $like, $like);
        }
        $rows = $db->rows($sql . ' ORDER BY uses DESC, title ASC LIMIT 200', ...$args);

        return $this->ok(['shortcuts' => array_map([$this, 'present'], $rows)]);
    }

    public function create(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $data = $this->clean($this->body($request));
        if ($data instanceof WP_Error) {
            return $data;
        }
        $shared = ! empty($this->body($request)['shared']);
        if ($shared && ! current_user_can(Capabilities::MANAGE_CHATS)) {
            return new WP_Error('rest_forbidden', __('Only managers can add shared replies.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
        }
        $data['owner_user_id'] = $shared ? null : get_current_user_id();
        $data['uses'] = 0;
        $id = $this->plugin->db()->insert('shortcuts', $data);

        return $this->ok(['shortcut' => $this->present($this->row($id) ?? [])], 201);
    }

    public function update(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $row = $this->editable((int) $request->get_param('id'));
        if ($row instanceof WP_Error) {
            return $row;
        }
        $data = $this->clean($this->body($request) + ['bang' => $row['bang'], 'title' => $row['title'], 'body' => $row['body']]);
        if (! $data instanceof WP_Error && ! array_key_exists('actions', $this->body($request))) {
            unset($data['actions']); // keep what is there
        }
        if ($data instanceof WP_Error) {
            return $data;
        }
        $this->plugin->db()->update('shortcuts', $data, ['id' => (int) $row['id']]);

        return $this->ok(['shortcut' => $this->present($this->row((int) $row['id']) ?? [])]);
    }

    public function delete(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $row = $this->editable((int) $request->get_param('id'));
        if ($row instanceof WP_Error) {
            return $row;
        }
        $this->plugin->db()->delete('shortcuts', ['id' => (int) $row['id']]);

        return $this->ok(['deleted' => true]);
    }

    public function used(WP_REST_Request $request): WP_REST_Response
    {
        $db = $this->plugin->db();
        $db->query('UPDATE ' . $db->table('shortcuts') . ' SET uses = uses + 1 WHERE id = %d AND (owner_user_id IS NULL OR owner_user_id = %d)', (int) $request->get_param('id'), get_current_user_id());

        return $this->ok(['ok' => true]);
    }

    /** @return array<string, mixed>|WP_Error */
    private function editable(int $id): array|WP_Error
    {
        $row = $this->row($id);
        $mine = $row !== null && (int) ($row['owner_user_id'] ?? 0) === get_current_user_id();
        $shared = $row !== null && $row['owner_user_id'] === null;
        if ($row === null || (! $mine && ! $shared)) {
            return new WP_Error('silc_not_found', __('Not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }
        if ($shared && ! current_user_can(Capabilities::MANAGE_CHATS)) {
            return new WP_Error('rest_forbidden', __('Only managers can change shared replies.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
        }

        return $row;
    }

    /** @return array<string, mixed>|null */
    private function row(int $id): ?array
    {
        return $this->plugin->db()->row('SELECT * FROM ' . $this->plugin->db()->table('shortcuts') . ' WHERE id = %d', $id);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>|WP_Error
     */
    private function clean(array $body): array|WP_Error
    {
        $bang = strtolower(trim((string) ($body['bang'] ?? ''), " !\t\n"));
        $bang = (string) preg_replace('/[^a-z0-9_-]/', '', $bang);
        $title = mb_substr(sanitize_text_field((string) ($body['title'] ?? '')), 0, 191);
        $text = mb_substr(trim(str_replace("\r\n", "\n", (string) ($body['body'] ?? ''))), 0, 10000);
        $fields = [];
        if ($bang === '' || strlen($bang) > 64) {
            $fields['bang'] = __('Use letters, numbers, - or _ (up to 64).', 'sales-igniter-live-chat-ai-chatbot-lite');
        }
        if ($title === '') {
            $fields['title'] = __('Give it a title.', 'sales-igniter-live-chat-ai-chatbot-lite');
        }
        if ($text === '') {
            $fields['body'] = __('Write the reply.', 'sales-igniter-live-chat-ai-chatbot-lite');
        }
        if ($fields !== []) {
            return new WP_Error('silc_invalid', __('Please fix the highlighted fields.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400, 'fields' => $fields]);
        }

        $data = ['bang' => $bang, 'title' => $title, 'body' => $text];
        if (array_key_exists('actions', $body)) {
            $actions = (array) apply_filters('silc_shortcut_actions', [], $body['actions'], 'save');
            $data['actions'] = $actions === [] ? null : Db::json($actions);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'bang' => (string) ($row['bang'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'body' => (string) ($row['body'] ?? ''),
            'shared' => ($row['owner_user_id'] ?? null) === null,
            'uses' => (int) ($row['uses'] ?? 0),
            'actions' => (object) apply_filters('silc_shortcut_actions', [], Db::fromJson($row['actions'] ?? null), 'show'),
        ];
    }
}
