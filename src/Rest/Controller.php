<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Shared helpers for the `silc/v1` routes. Operator routes use the WordPress cookie, the REST nonce and a
 * capability; visitor routes use the device cookie, the `X-SILC` header and rate limits (see VisitorController).
 * Every response is `no-store` unless a route says otherwise.
 */
abstract class Controller
{
    /** Not NAMESPACE: PHP 8.6 deprecates a class constant of that name (renamed in 1.0.6, add-on contract version 2). */
    public const REST_NAMESPACE = 'silc/v1';

    public function __construct(protected readonly Plugin $plugin)
    {
    }

    abstract public function register(): void;

    /** A permission callback that needs a capability (and so a logged-in user with a valid REST nonce). */
    protected function can(string $capability): callable
    {
        return static function () use ($capability): bool|WP_Error {
            if (! is_user_logged_in()) {
                return new WP_Error('rest_not_logged_in', __('Please log in again.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 401]);
            }
            if (! current_user_can($capability)) {
                return new WP_Error('rest_forbidden', __('You are not allowed to do that.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
            }

            return true;
        };
    }

    // Explicit permission callbacks. Each one answers for a whole class of routes: a logged-in user (the REST nonce
    // is checked by WordPress's cookie authentication) who has the capability. Anything else is a 401 or 403 error.

    /** Answering chats: the inbox, contacts, saved replies, notifications. */
    public function canAnswer(): bool|WP_Error
    {
        return $this->denied() ?? current_user_can(Capabilities::ANSWER) ?: $this->forbidden();
    }

    /** Seeing every chat, assigning, merging and blocking. */
    public function canManageChats(): bool|WP_Error
    {
        return $this->denied() ?? current_user_can(Capabilities::MANAGE_CHATS) ?: $this->forbidden();
    }

    /** Changing settings, the AI, the team and the knowledge. */
    public function canManageSettings(): bool|WP_Error
    {
        return $this->denied() ?? current_user_can(Capabilities::MANAGE_SETTINGS) ?: $this->forbidden();
    }

    /** Exporting and erasing a person's data. */
    public function canExportContacts(): bool|WP_Error
    {
        return $this->denied() ?? current_user_can(Capabilities::EXPORT_CONTACTS) ?: $this->forbidden();
    }

    private function denied(): ?WP_Error
    {
        return is_user_logged_in() ? null : new WP_Error('rest_not_logged_in', __('Please log in again.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 401]);
    }

    private function forbidden(): WP_Error
    {
        return new WP_Error('rest_forbidden', __('You are not allowed to do that.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
    }

    protected function ok(mixed $data, int $status = 200): WP_REST_Response
    {
        $response = new WP_REST_Response($data, $status);
        $response->header('Cache-Control', 'no-store');

        return $response;
    }

    /** @return array<string, mixed> */
    protected function body(WP_REST_Request $request): array
    {
        $json = $request->get_json_params();

        return is_array($json) ? $json : $request->get_body_params();
    }
}
