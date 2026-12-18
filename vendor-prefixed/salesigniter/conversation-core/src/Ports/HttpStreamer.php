<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http\HttpStream;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http\HttpStreamException;

/**
 * An HTTP POST transport for the AI drivers (CORE-SPEC §3, 0.2). `post()` returns an `HttpStream`
 * providing the response status and body chunks through `HttpStream::chunks()`.
 */
interface HttpStreamer
{
    /**
     * @param array<string, string> $headers
     * @throws HttpStreamException when the server can't be reached or doesn't answer within the connect timeout
     */
    public function post(string $url, array $headers, string $body, int $connectTimeoutSeconds = 15, int $timeoutSeconds = 180): HttpStream;
}
