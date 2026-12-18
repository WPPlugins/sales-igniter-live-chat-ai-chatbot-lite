<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat;

/**
 * Asset versions and caching plugins (go-live 2026-10-12: after an update WP Rocket kept serving its minified copy of
 * the old widget loader next to the new chat bundle, and the chat didn't open for 16 minutes).
 *
 * - Every enqueued file's `ver` is a hash of the file itself, read when the page is built, so any new build changes
 *   every asset address, whatever the plugin version says and however the files were copied (a zip keeps old
 *   modification times). Hashing the small built files costs well under a millisecond per page.
 * - The widget's scripts are already minified: optimisation plugins are asked to leave them alone, because some
 *   (WP Rocket) keep a minified copy by file path only and never look at `ver`.
 */
final class Assets
{
    /** @var array<string, string> path => version, for this request */
    private static array $versions = [];

    /** The version for a file in the plugin (relative path): the first 12 characters of its SHA-256. */
    public static function version(string $relative): string
    {
        return self::versionOf(Plugin::path($relative));
    }

    /** The same for any file (absolute path); the plugin version when it can't be read. */
    public static function versionOf(string $file): string
    {
        if (isset(self::$versions[$file])) {
            return self::$versions[$file];
        }
        $hash = is_readable($file) ? hash_file('sha256', $file) : false;

        return self::$versions[$file] = is_string($hash) ? substr($hash, 0, 12) : SILC_VERSION;
    }

    /** Forgets the versions worked out in this request (tests, and after a rebuild in the same request). */
    public static function forget(): void
    {
        self::$versions = [];
    }

    /** Keeps the widget's scripts out of the common optimisation plugins' minify and combine steps. */
    public static function excludeFromOptimisers(string $handle, string $dir): void
    {
        self::excludeUrlFromOptimisers($handle, Plugin::url($dir));
    }

    /** The same for a folder given by its address. */
    public static function excludeUrlFromOptimisers(string $handle, string $url): void
    {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        // WP Rocket: URL patterns left out of minify / combine
        add_filter('rocket_exclude_js', static fn ($list): array => array_merge((array) $list, [$path . '(.*).js']));
        // LiteSpeed Cache: URL parts left out of JS minify / combine
        add_filter('litespeed_optimize_js_excludes', static fn ($list): array => array_merge((array) $list, [$path]));
        // Autoptimize: comma-separated URL parts
        add_filter('autoptimize_filter_js_exclude', static fn ($list): string => trim((string) $list . ', ' . $path, ', '));
        // SiteGround Optimizer: script handles
        add_filter('sgo_js_minify_exclude', static fn ($list): array => array_merge((array) $list, [$handle]));
        add_filter('sgo_javascript_combine_exclude', static fn ($list): array => array_merge((array) $list, [$handle]));
    }
}
