<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm;

/** A plain one-shot completion (summaries, "suggest a reply", an eval judge): no knowledge, no tools. */
interface Completes
{
    /**
     * @param array<string, mixed>|null $jsonSchema ask for JSON matching this schema
     * @return array{text: string, error: ?string, usage: array{input: int, output: int, cache_read: int, cache_write: int, cost_usd: float, cost_source: string}}
     */
    public function complete(string $system, string $user, ?array $jsonSchema = null, int $maxTokens = 4000): array;
}
