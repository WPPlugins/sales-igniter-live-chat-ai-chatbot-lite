<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http\HttpStream;

/**
 * WordPress HTTP API response wrapper for the AI drivers.
 *
 * The WordPress HTTP API returns once the full response has arrived; `chunks()` yields the response
 * line by line so the core's SSE drivers parse streaming payloads without using raw cURL.
 */
final class WpHttpStream implements HttpStream
{
    private bool $closed = false;

    public function __construct(
        private readonly int $status,
        private readonly string $body,
    ) {
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return iterable<string> */
    public function chunks(): iterable
    {
        if ($this->closed || $this->body === '') {
            return;
        }
        $offset = 0;
        $length = strlen($this->body);
        while (! $this->closed && $offset < $length) {
            $nl = strpos($this->body, "\n", $offset);
            if ($nl === false) {
                yield substr($this->body, $offset);
                break;
            }
            yield substr($this->body, $offset, $nl - $offset + 1);
            $offset = $nl + 1;
        }
    }

    public function body(): string
    {
        return $this->body;
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
