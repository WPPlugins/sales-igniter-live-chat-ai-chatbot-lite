<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Inbox\Access;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * An operator's notifications (PLAN §13): `GET /notifications` (what the site allows) and
 * `GET /notifications/summary/{conversation}` (what a notification about a chat says, for the in-app one: the
 * visitor's whole last message).
 */
class NotificationsController extends Controller
{
    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/notifications', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'overview'],
            'permission_callback' => [$this, 'canAnswer'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/notifications/summary/(?P<id>[0-9A-Za-z]{26})', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'summary'],
            'permission_callback' => [$this, 'canAnswer'],
        ]);
    }

    public function overview(WP_REST_Request $request): WP_REST_Response
    {
        return $this->ok($this->state((string) $request->get_param('endpoint')));
    }

    public function summary(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->plugin->core()->conversations()->findByPublicId(strtoupper((string) $request->get_param('id')));
        if ($conversation === null || ! Access::canSee(get_current_user_id(), $conversation)) {
            return new WP_Error('silc_not_found', __('That conversation does not exist.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }

        // the browser notification shows the whole message (the operator may be away from the chat)
        return $this->ok(['summary' => $this->plugin->notifier()->summary($conversation, 'message', true)]);
    }

    /** @return array<string, mixed> */
    protected function state(string $endpoint): array
    {
        $settings = $this->plugin->settings();

        return (array) apply_filters('silc_notifications_state', [
            'sound' => $settings->bool('notify.sound'),
            'browser' => $settings->bool('notify.browser'),
        ], $endpoint);
    }
}
