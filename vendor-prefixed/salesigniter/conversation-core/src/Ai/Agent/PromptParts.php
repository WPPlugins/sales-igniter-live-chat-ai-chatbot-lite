<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

/**
 * What the platform gives for one AI turn, in cache order: the system prompt (static), the knowledge (retrieved
 * sections: doc_id, section, title, heading, url, text), the per-conversation context (who, which page, who is
 * online, facts), and the model settings.
 */
final class PromptParts
{
    /** @param list<array<string, mixed>> $knowledge */
    public function __construct(
        public readonly string $system,
        public readonly array $knowledge = [],
        public readonly string $context = '',
        public readonly ?string $effort = 'low',
        public readonly int $maxTokens = 2000,
    ) {
    }
}
