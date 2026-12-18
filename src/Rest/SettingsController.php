<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Settings\SetupChecklist;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Settings (PLAN §10 "Settings", §14.1): the schema for the admin app's forms, read and write one screen, and
 * export/import as JSON without secrets. Administrators only (`silc_manage_settings`).
 */
final class SettingsController extends Controller
{
    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/settings/schema', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => fn () => $this->ok($this->plugin->registry()->schema()),
            'permission_callback' => [$this, 'canManageSettings'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/settings/export', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => fn () => $this->ok($this->plugin->settings()->export()),
            'permission_callback' => [$this, 'canManageSettings'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/settings/import', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'import'],
            'permission_callback' => [$this, 'canManageSettings'],
        ]);
        // the setup checklist shown in the inbox (QA LC-QA-12)
        register_rest_route(self::REST_NAMESPACE, '/setup', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => fn () => $this->ok((new SetupChecklist($this->plugin))->read(get_current_user_id())),
                'permission_callback' => [$this, 'canManageSettings'],
            ],
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => function (WP_REST_Request $request) {
                    $checklist = new SetupChecklist($this->plugin);
                    $checklist->dismiss(! empty($this->body($request)['dismissed']));

                    return $this->ok($checklist->read(get_current_user_id()));
                },
                'permission_callback' => [$this, 'canManageSettings'],
            ],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/settings/(?P<screen>[a-z_]+)', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'read'],
                'permission_callback' => [$this, 'canManageSettings'],
            ],
            [
                'methods' => 'PUT, PATCH, POST',
                'callback' => [$this, 'write'],
                'permission_callback' => [$this, 'canManageSettings'],
            ],
        ]);
    }

    public function read(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $screen = (string) $request['screen'];
        if ($screen !== 'all' && ! isset($this->plugin->registry()->screens()[$screen])) {
            return new WP_Error('silc_unknown_screen', __('There is no such settings screen.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }

        return $this->ok(['values' => $this->plugin->settings()->values($screen === 'all' ? null : $screen)]);
    }

    public function write(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $screen = (string) $request['screen'];
        $registry = $this->plugin->registry();
        if (! isset($registry->screens()[$screen])) {
            return new WP_Error('silc_unknown_screen', __('There is no such settings screen.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }
        $body = $this->body($request);
        $values = is_array($body['values'] ?? null) ? $body['values'] : $body;
        foreach (array_keys($values) as $key) {
            $def = $registry->get((string) $key);
            if ($def === null || $def['screen'] !== $screen) {
                return new WP_Error('silc_invalid_settings', __('Some settings need fixing.', 'sales-igniter-live-chat-ai-chatbot-lite'), [
                    'status' => 400,
                    'fields' => [(string) $key => __('This setting is not on this screen.', 'sales-igniter-live-chat-ai-chatbot-lite')],
                ]);
            }
        }
        $result = $this->plugin->settings()->update($values);
        if ($result instanceof WP_Error) {
            return $result;
        }

        return $this->ok(['values' => $this->plugin->settings()->values($screen)]);
    }

    public function import(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $result = $this->plugin->settings()->import($this->body($request));

        return $result instanceof WP_Error ? $result : $this->ok($result);
    }
}
