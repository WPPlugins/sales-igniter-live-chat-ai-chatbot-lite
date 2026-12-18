<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http\HttpStream;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http\HttpStreamException;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\HttpStreamer;

/**
 * WordPress HTTP API transport (`wp_remote_post()`) for the AI model drivers.
 *
 * Uses WordPress's own HTTP layer (honouring WordPress proxy settings, TLS verification and
 * `pre_http_request` filters) instead of calling cURL directly.
 */
final class WpHttpStreamer implements HttpStreamer
{
    /** @param array<string, string> $headers */
    public function post(string $url, array $headers, string $body, int $connectTimeoutSeconds = 15, int $timeoutSeconds = 180): HttpStream
    {
        $timeout = max(1, $timeoutSeconds, $connectTimeoutSeconds);
        $response = wp_remote_post($url, [
            'headers' => $headers,
            'body' => $body,
            'timeout' => $timeout,
            'redirection' => 0,
            'sslverify' => true,
            'httpversion' => '1.1',
            'data_format' => 'body',
        ]);
        if (is_wp_error($response)) {
            $code = (string) $response->get_error_code();
            $message = strtolower((string) $response->get_error_message());
            $timedOut = $code === 'http_request_timed_out'
                || str_contains($message, 'timed out')
                || str_contains($message, 'timeout');

            if ($timedOut) {
                throw new HttpStreamException('The model provider did not answer in time.', true);
            }

            throw new HttpStreamException('The model provider could not be reached.', false);
        }

        return new WpHttpStream(
            (int) wp_remote_retrieve_response_code($response),
            (string) wp_remote_retrieve_body($response)
        );
    }
}
