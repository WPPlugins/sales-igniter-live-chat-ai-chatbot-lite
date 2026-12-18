<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Install;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Data\LocalFiles;

/**
 * Deleting the plugin (uninstall.php; QA LC-QA-30). Capabilities, the role and every scheduled event always go. With
 * "Delete all chat data when the plugin is deleted" on, so does everything else the plugin kept: its tables, every
 * `silc_` option and transient, every `silc_` user meta (saved views, sidebar layout), and the private files folder
 * (chat files). Matching on the prefix means a setting added later can't be forgotten.
 */
final class Uninstaller
{
    public const PREFIX = 'silc_';

    public static function run(): void
    {
        Capabilities::uninstall();
        self::clearSchedules();
        $settings = get_option('silc_settings', []);
        if (is_array($settings) && ! empty($settings['privacy.delete_data_on_uninstall'])) {
            Schema::drop();
            self::deleteData();
        }
    }

    /** Every scheduled `silc_*` event (the minute tick, the daily job, knowledge indexing). */
    public static function clearSchedules(): void
    {
        $crons = function_exists('_get_cron_array') ? _get_cron_array() : [];
        $hooks = [Installer::CRON_HOOK, Installer::DAILY_HOOK];
        foreach (is_array($crons) ? $crons : [] as $events) {
            foreach (array_keys(is_array($events) ? $events : []) as $hook) {
                if (str_starts_with((string) $hook, self::PREFIX)) {
                    $hooks[] = (string) $hook;
                }
            }
        }
        foreach (array_unique($hooks) as $hook) {
            wp_unschedule_hook($hook);
        }
    }

    /** Options, transients, user meta and the private files, all by the `silc_` prefix. */
    public static function deleteData(): void
    {
        global $wpdb;
        $like = $wpdb->esc_like(self::PREFIX) . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once, when the plugin is deleted: nothing to cache
        $names = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
            $like,
            $wpdb->esc_like('_transient_' . self::PREFIX) . '%',
            $wpdb->esc_like('_transient_timeout_' . self::PREFIX) . '%'
        ));
        foreach ($names as $name) {
            delete_option((string) $name);
        }
        wp_cache_delete('alloptions', 'options');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once, when the plugin is deleted: nothing to cache
        foreach ($wpdb->get_col($wpdb->prepare("SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like)) as $key) {
            delete_metadata('user', 0, (string) $key, '', true);
        }
        $uploads = wp_upload_dir(null, false);
        self::removeDir(trailingslashit((string) $uploads['basedir']) . 'silc-private');
    }

    private static function removeDir(string $dir): void
    {
        if (! is_dir($dir) || is_link($dir)) {
            return;
        }
        $files = LocalFiles::direct();
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir() && ! $item->isLink()) {
                $files->rmdir($item->getPathname());
            } else {
                wp_delete_file($item->getPathname());
            }
        }
        $files->rmdir($dir);
    }
}
