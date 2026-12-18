<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm;

/** What an AI model supports (citations, caching, context size, tool use and privacy). */
final class Capabilities
{
    public function __construct(
        public readonly bool $nativeCitations = false,
        public readonly string $promptCaching = 'implicit', // explicit | implicit | none
        public readonly bool $midConversationSystem = false,
        public readonly int $contextWindow = 200000,
        public readonly bool $tools = true,
        public readonly bool $toolsRunRemotely = false,
        public readonly bool $piiAllowed = false,
    ) {
    }
}
