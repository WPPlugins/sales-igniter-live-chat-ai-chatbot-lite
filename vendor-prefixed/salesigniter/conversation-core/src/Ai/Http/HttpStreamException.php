<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http;

use RuntimeException;

/** The model provider could not be reached or the connection broke. Never carries the request (it holds keys). */
final class HttpStreamException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $timedOut = false)
    {
        parent::__construct($message);
    }
}
