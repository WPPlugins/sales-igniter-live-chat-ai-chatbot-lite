<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

/**
 * Server-sent events for the AI's answer (`POST /visitor/conversations/{id}/ai` with `Accept: text/event-stream`).
 * Output buffers are flushed, nginx buffering is switched off for the response, and a padding comment pushes the
 * first bytes past proxies that hold small responses. Where something still buffers, the visitor gets the whole
 * answer at the end instead of word by word; the `done` event makes that harmless. The answer keeps going if the
 * visitor closes the tab (it is saved and reaches them like any message).
 */
final class Sse
{
    public static function wanted(string $accept): bool
    {
        return str_contains(strtolower($accept), 'text/event-stream');
    }

    public static function start(): void
    {
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(180); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions.Discouraged -- a streamed answer can outlast the default limit
        }
        while (ob_get_level() > 0) {
            @ob_end_flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        }
        if (! headers_sent()) {
            status_header(200);
            header('Content-Type: text/event-stream; charset=utf-8');
            header('Cache-Control: no-store, no-transform');
            header('X-Accel-Buffering: no');
            header('X-Content-Type-Options: nosniff');
            // the REST server's headers come too late for a stream: anything else it needs goes here
            do_action('silc_stream_headers');
        }
        echo ':' . str_repeat(' ', 2048) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput
        flush();
    }

    /** @param array<string, mixed> $data */
    public static function send(string $event, array $data): void
    {
        echo 'event: ' . preg_replace('/[^a-z_]/', '', $event) . "\ndata: " . wp_json_encode($data) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput
        flush();
    }

    public static function end(): never
    {
        flush();
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        exit;
    }
}
