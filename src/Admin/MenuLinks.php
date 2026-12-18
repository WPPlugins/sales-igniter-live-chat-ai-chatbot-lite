<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Admin;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Module;
use SalesIgniter\LiveChat\Plugin;

/**
 * The plain links into the app: the items under "Live chat" in the WordPress menu, and Settings and Upgrade in this
 * plugin's row on the Plugins screen. The screens themselves are the app's (`#/ai`, `#/settings`, `#/upgrade`).
 */
final class MenuLinks implements Module
{
    public function register(Plugin $plugin): void
    {
        add_action('admin_menu', [$this, 'menu'], 20);
        add_filter('plugin_action_links_' . plugin_basename(SILC_FILE), [$this, 'row']);
    }

    /**
     * @return array<string, array{title: string, cap: string, row: bool}> by the app's address: '' is the inbox
     */
    public static function links(): array
    {
        return (array) apply_filters('silc_admin_links', [
            '' => ['title' => __('Inbox', 'sales-igniter-live-chat-ai-chatbot-lite'), 'cap' => Capabilities::ANSWER, 'row' => false],
            'ai' => ['title' => __('AI chatbot', 'sales-igniter-live-chat-ai-chatbot-lite'), 'cap' => Capabilities::MANAGE_SETTINGS, 'row' => false],
            'settings' => ['title' => __('Settings', 'sales-igniter-live-chat-ai-chatbot-lite'), 'cap' => Capabilities::MANAGE_SETTINGS, 'row' => true],
            'upgrade' => ['title' => __('Upgrade', 'sales-igniter-live-chat-ai-chatbot-lite'), 'cap' => Capabilities::MANAGE_SETTINGS, 'row' => true],
        ]);
    }

    public function menu(): void
    {
        foreach (self::links() as $screen => $link) {
            $slug = $screen === '' ? AdminApp::SLUG : 'admin.php?page=' . AdminApp::SLUG . '#/' . $screen;
            add_submenu_page(AdminApp::SLUG, $link['title'], $link['title'], $link['cap'], $slug);
        }
    }

    /**
     * @param array<int|string, string> $actions
     * @return array<int|string, string>
     */
    public function row(array $actions): array
    {
        $links = [];
        foreach (self::links() as $screen => $link) {
            if ($link['row'] && current_user_can($link['cap'])) {
                $address = admin_url('admin.php?page=' . AdminApp::SLUG . '#/' . $screen);
                $links[] = '<a href="' . esc_url($address) . '">' . esc_html($link['title']) . '</a>';
            }
        }

        return array_merge($links, $actions);
    }
}
