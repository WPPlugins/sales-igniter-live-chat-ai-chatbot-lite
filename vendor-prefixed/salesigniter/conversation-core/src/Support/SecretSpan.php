<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Support;

/**
 * One likely secret `SecretFinder` found: its kind, where the secret part sits (byte offset and length in the text),
 * the secret part itself (never logged or stored), and what it looks like (`label`, `type`, `fields`: host, port,
 * username, secretKind).
 */
final class SecretSpan
{
    /** @param array<string, string|int> $fields */
    public function __construct(
        public readonly string $kind,
        public readonly int $offset,
        public readonly int $length,
        public readonly string $value,
        public readonly ?string $label = null,
        public readonly ?string $type = null,
        public readonly array $fields = [],
    ) {
    }

    public function end(): int
    {
        return $this->offset + $this->length;
    }
}
