<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat;

/**
 * Capabilities and the "Chat operator" role (PLAN §12). Administrators get every capability; operators answer chats.
 * Shop managers and editors get nothing unless an administrator grants it.
 */
final class Capabilities
{
    public const ANSWER = 'silc_answer_chats';

    public const MANAGE_CHATS = 'silc_manage_chats';

    public const MANAGE_SETTINGS = 'silc_manage_settings';

    public const EXPORT_CONTACTS = 'silc_export_contacts';

    public const ROLE = 'silc_operator';

    private const PREFIX = 'silc_';

    /** @return array<string, string> capability => what it allows (shown on the Operators screen) */
    public static function all(): array
    {
        return (array) apply_filters('silc_capabilities', [
            self::ANSWER => __('Answer chats: inbox, contacts, replies, notes, take over', 'sales-igniter-live-chat-ai-chatbot-lite'),
            self::MANAGE_CHATS => __('See all chats, reassign, delete conversations, merge contacts', 'sales-igniter-live-chat-ai-chatbot-lite'),
            self::MANAGE_SETTINGS => __('Change AI, routing, widget and operator settings', 'sales-igniter-live-chat-ai-chatbot-lite'),
            self::EXPORT_CONTACTS => __('Export and delete people', 'sales-igniter-live-chat-ai-chatbot-lite'),
        ]);
    }

    /** @return list<string> */
    public static function operatorCaps(): array
    {
        return array_values((array) apply_filters('silc_operator_capabilities', [self::ANSWER]));
    }

    public static function install(): void
    {
        $admin = get_role('administrator');
        if ($admin !== null) {
            foreach (array_keys(self::all()) as $cap) {
                $admin->add_cap($cap);
            }
        }
        $caps = ['read' => true];
        foreach (self::operatorCaps() as $cap) {
            $caps[$cap] = true;
        }
        $role = get_role(self::ROLE);
        if ($role === null) {
            add_role(self::ROLE, __('Chat operator', 'sales-igniter-live-chat-ai-chatbot-lite'), $caps);
        } else {
            foreach ($caps as $cap => $grant) {
                $role->add_cap($cap, $grant);
            }
        }
    }

    /** Every capability of ours goes, by its prefix: from each role, and from each person it was given to. */
    public static function uninstall(): void
    {
        foreach (wp_roles()->role_objects as $role) {
            foreach (array_keys($role->capabilities) as $cap) {
                if (str_starts_with((string) $cap, self::PREFIX)) {
                    $role->remove_cap((string) $cap);
                }
            }
        }
        remove_role(self::ROLE);
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once, when the plugin is deleted: nothing to cache
        $users = $wpdb->get_col($wpdb->prepare(
            "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s",
            $wpdb->get_blog_prefix() . 'capabilities',
            '%' . $wpdb->esc_like(self::PREFIX) . '%'
        ));
        foreach ($users as $id) {
            $user = get_userdata((int) $id);
            if (! $user instanceof \WP_User) {
                continue;
            }
            foreach (array_keys($user->caps) as $cap) {
                if (str_starts_with((string) $cap, self::PREFIX) && $cap !== self::ROLE) {
                    $user->remove_cap((string) $cap);
                }
            }
        }
    }
}
