<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Capabilities;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/** The team on the Routing screen: who answers chats, and how many each person takes at once. */
final class TeamController extends Controller
{
    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/team', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'team'],
            'permission_callback' => [$this, 'canManageSettings'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/team/(?P<id>\d+)', [
            'methods' => 'PUT, PATCH',
            'callback' => [$this, 'update'],
            'permission_callback' => [$this, 'canManageSettings'],
        ]);
    }

    public function team(): WP_REST_Response
    {
        return $this->ok(['team' => $this->plugin->operators()->team(), 'groups' => $this->plugin->operators()->groups()]);
    }

    public function update(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        if (! isset($this->plugin->operators()->users()[$id])) {
            return new WP_Error('silc_not_found', __('That person does not answer chats.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }
        $body = $this->body($request);
        $max = (int) ($body['maxChats'] ?? 0);
        if ($max < 0 || $max > 100) {
            return new WP_Error('silc_invalid', __('Use 0 (the team default) to 100 chats.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400, 'fields' => ['maxChats' => 'range']]);
        }
        // groups that aren't in the request stay as they are
        $groups = $body['groups'] ?? $this->groupsOf($id);
        if (is_string($groups)) {
            $groups = preg_split('/\s*,\s*/', $groups, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $this->plugin->operators()->saveProfile($id, $max, is_array($groups) ? array_map('strval', $groups) : []);
        $this->plugin->db()->insert('audit', [
            'user_id' => get_current_user_id(),
            'action' => 'operator.update',
            'object' => 'operator',
            'object_id' => $id,
            'data' => null,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);

        return $this->team();
    }

    /** @return list<string> */
    private function groupsOf(int $id): array
    {
        foreach ($this->plugin->operators()->team() as $member) {
            if ($member['id'] === $id) {
                return array_values((array) $member['groups']);
            }
        }

        return [];
    }
}
