<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Server;

/**
 * A file as a REST response body. The REST server would JSON-encode it; `serve()` (on `rest_pre_serve_request`)
 * streams the bytes instead, with headers that stop browsers from sniffing or rendering anything risky.
 */
final class FileBody
{
    public function __construct(
        public readonly string $path,
        public readonly string $mime,
        public readonly string $filename,
        public readonly bool $inline,
    ) {
    }

    public static function register(): void
    {
        add_filter('rest_pre_serve_request', [self::class, 'serve'], 10, 4);
    }

    public static function serve(bool $served, WP_HTTP_Response $result, WP_REST_Request $request, WP_REST_Server $server): bool
    {
        $body = $result->get_data();
        if ($served || ! $body instanceof self) {
            return $served;
        }
        if (! headers_sent()) {
            header('Content-Type: ' . $body->mime);
            header('Content-Length: ' . (string) filesize($body->path));
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
            header('Cache-Control: private, max-age=86400');
            $name = rawurlencode($body->filename);
            header(($body->inline ? 'Content-Disposition: inline' : 'Content-Disposition: attachment') . "; filename*=UTF-8''" . $name);
        }
        readfile($body->path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams a private file; the WP_Filesystem methods read it all into memory

        return true;
    }
}
