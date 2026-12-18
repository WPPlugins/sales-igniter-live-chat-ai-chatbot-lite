<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Notifications;

use SalesIgniter\LiveChat\Admin\AdminApp;
use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Inbox\InboxQuery;
use SalesIgniter\LiveChat\Module;
use SalesIgniter\LiveChat\Plugin;
use WP_Admin_Bar;

/**
 * Notifications outside the chat screens (PLAN §13):
 * - the unread count in the WordPress admin bar on every other admin page, kept fresh by Heartbeat;
 * - the team's alerts (`Notifier`, `EmailAlerts`, `MessageLeftAlerts`).
 */
final class NotificationsModule implements Module
{
    public function register(Plugin $plugin): void
    {
        add_action('silc_event', static function (string $channel, string $event, array $payload): void {
            Plugin::instance()->notifier()->onEvent($channel, $event, $payload);
        }, 15, 3);
        add_action('admin_bar_menu', [$this, 'adminBar'], 80);
        add_filter('heartbeat_received', [$this, 'heartbeat'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'adminBarScript']);
        add_filter('silc_tick_steps', static function (array $steps, Plugin $plugin): array {
            $steps['left'] = static fn (): string => (new MessageLeftAlerts($plugin))->run() . ' message alerts sent';
            $steps['alerts'] = static fn (): string => (new EmailAlerts($plugin))->run() . ' email alerts sent';

            return $steps;
        }, 10, 2);
    }

    public function adminBar(WP_Admin_Bar $bar): void
    {
        if (! is_admin_bar_showing() || ! current_user_can(Capabilities::ANSWER) || AdminApp::isAppScreen()) {
            return;
        }
        $unread = $this->unread(get_current_user_id());
        $bar->add_node([
            'id' => 'silc-unread',
            'title' => '<span class="ab-icon dashicons dashicons-format-chat" aria-hidden="true"></span><span class="ab-label">'
                . esc_html__('Live chat', 'sales-igniter-live-chat-ai-chatbot-lite') . '</span><span class="silc-ab-count' . ($unread > 0 ? '' : ' is-zero') . '">'
                . '<span aria-hidden="true">' . (int) $unread . '</span><span class="screen-reader-text">'
                /* translators: %d: unread messages */
                . esc_html(sprintf(_n('%d unread message', '%d unread messages', $unread, 'sales-igniter-live-chat-ai-chatbot-lite'), $unread)) . '</span></span>',
            'href' => admin_url('admin.php?page=' . AdminApp::SLUG),
        ]);
    }

    /** Heartbeat (every 15–60 s on admin pages): the admin-bar count. */
    public function heartbeat(array $response, array $data): array
    {
        if (! empty($data['silc_unread']) && current_user_can(Capabilities::ANSWER)) {
            $response['silc_unread'] = $this->unread(get_current_user_id());
        }

        return $response;
    }

    public function adminBarScript(string $hook): void
    {
        if ($hook === 'toplevel_page_' . AdminApp::SLUG || ! is_admin_bar_showing() || ! current_user_can(Capabilities::ANSWER)) {
            return;
        }
        wp_enqueue_script('heartbeat');
        $labels = wp_json_encode([
            /* translators: %d: unread messages */
            'one' => __('1 unread message', 'sales-igniter-live-chat-ai-chatbot-lite'),
            /* translators: %d: unread messages */
            'many' => __('%d unread messages', 'sales-igniter-live-chat-ai-chatbot-lite'),
        ]);
        wp_add_inline_script('heartbeat', implode("\n", [
            '(function ($, labels) {',
            '  if (!$) { return; }',
            '  $(document).on(\'heartbeat-send\', function (e, data) { data.silc_unread = 1; });',
            '  $(document).on(\'heartbeat-tick\', function (e, data) {',
            '    if (typeof data.silc_unread === \'undefined\') { return; }',
            '    var n = parseInt(data.silc_unread, 10) || 0;',
            '    var el = document.querySelector(\'#wp-admin-bar-silc-unread .silc-ab-count\');',
            '    if (!el) { return; }',
            '    el.classList.toggle(\'is-zero\', n === 0);',
            '    el.firstChild.textContent = String(n);',
            '    el.lastChild.textContent = n === 1 ? labels.one : labels.many.replace(\'%d\', String(n));',
            '  });',
            '})(window.jQuery, ' . $labels . ');',
        ]));
        wp_add_inline_style('admin-bar', '#wpadminbar #wp-admin-bar-silc-unread .ab-icon:before{content:"\f125";top:2px}'
            . '#wpadminbar .silc-ab-count{display:inline-block;min-width:18px;height:18px;margin-left:6px;padding:0 5px;border-radius:9px;'
            . 'background:#f85112;color:#fff;font-size:11px;line-height:18px;text-align:center;box-sizing:border-box}'
            . '#wpadminbar .silc-ab-count.is-zero{display:none}');
    }

    private function unread(int $userId): int
    {
        return (new InboxQuery(Plugin::instance()->db(), Plugin::instance()->operators()))->counts($userId)['unread'];
    }
}
