<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Install;

use SalesIgniter\LiveChat\Capabilities;

/**
 * Activation, upgrades and deactivation. Activation works with defaults (PLAN §14.1 "defaults that work on
 * activation"): tables, capabilities, the minute cron. Data is only removed by uninstall.php, and only when the
 * "Delete all chat data when the plugin is deleted" setting is on.
 */
final class Installer
{
    public const OPTION = 'silc_installed_version';

    public const CRON_HOOK = 'silc_tick';

    public const CRON_SCHEDULE = 'silc_minute';

    public const DAILY_HOOK = 'silc_daily';

    public static function activate(): void
    {
        do_action('silc_before_activate', (int) get_option(Schema::OPTION, 0));
        Schema::install();
        Capabilities::install();
        self::scheduleCron();
        update_option(self::OPTION, SILC_VERSION, true);
        do_action('silc_activated');
    }

    public static function deactivate(): void
    {
        // every silc_* event, the knowledge indexing too (QA LC-QA-30); activation schedules what it needs again
        Uninstaller::clearSchedules();
        do_action('silc_deactivated');
    }

    /**
     * Runs on every boot (plugins_loaded 5): cheap when nothing changed. After an install or an update the
     * version's steps wait for `init` (priority 1): they translate (the operator role's name, every plugin's
     * cron_schedules labels while an event is scheduled), and a translation before `after_setup_theme` makes
     * WordPress 6.7+ report "Translation loading for the plugin's domain was triggered too early" (WordPress
     * registers the plugin's text domain itself, so on every site). From `init` on they run at once.
     */
    public static function maybeUpgrade(): void
    {
        add_filter('cron_schedules', [self::class, 'cronSchedules']);
        if (get_option(self::OPTION) === SILC_VERSION) {
            return;
        }
        if (! did_action('init')) {
            if (has_action('init', [self::class, 'upgrade']) === false) {
                add_action('init', [self::class, 'upgrade'], 1, 0);
            }

            return;
        }
        self::upgrade();
    }

    /** The steps of a new version: capabilities, the cron jobs; then the version is noted. */
    public static function upgrade(): void
    {
        if (get_option(self::OPTION) === SILC_VERSION) {
            return;
        }
        Capabilities::install();
        self::scheduleCron();
        do_action('silc_upgraded');
        update_option(self::OPTION, SILC_VERSION, true);
    }

    /**
     * @param array<string, array{interval: int, display: string}> $schedules
     * @return array<string, array{interval: int, display: string}>
     */
    public static function cronSchedules(array $schedules): array
    {
        $schedules[self::CRON_SCHEDULE] = ['interval' => 60, 'display' => __('Every minute (live chat)', 'sales-igniter-live-chat-ai-chatbot-lite')];

        return $schedules;
    }

    public static function scheduleCron(): void
    {
        add_filter('cron_schedules', [self::class, 'cronSchedules']);
        if (! wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + 60, self::CRON_SCHEDULE, self::CRON_HOOK);
        }
        if (! wp_next_scheduled(self::DAILY_HOOK)) {
            wp_schedule_event(time() + 3600, 'daily', self::DAILY_HOOK);
        }
    }
}
