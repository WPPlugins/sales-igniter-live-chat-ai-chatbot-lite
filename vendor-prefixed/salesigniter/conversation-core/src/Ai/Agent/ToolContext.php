<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

/**
 * Who the tools act for: always the verified conversation (no tool takes a contact id from the model). Platforms
 * add what their tools need in `attributes` (e.g. the WordPress user id, the shop id, the page the visitor is on).
 * In an eval run notifications are recorded, not sent.
 */
final class ToolContext
{
    /** @param array<string, mixed> $attributes */
    public function __construct(
        public readonly int $conversationId,
        public readonly string $conversationPublicId,
        public readonly ?int $contactId = null,
        public readonly array $attributes = [],
        public readonly bool $eval = false,
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
