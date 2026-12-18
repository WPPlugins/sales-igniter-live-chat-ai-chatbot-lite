<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;

/**
 * One AI turn: the final text (markers removed), its citations, the tool calls, the raw turns for replay, usage and
 * cost, timing, and what happened (an error, a hand-over request, a fallback model, an answer the review blocked, or
 * why nothing was saved).
 */
final class TurnResult
{
    public const SKIPPED_NOT_AI = 'not_ai';
    public const SKIPPED_DROPPED = 'dropped';

    /**
     * @param list<array<string, mixed>> $citations
     * @param list<array{name: string, input: mixed, result: mixed}> $toolCalls
     * @param list<array<string, mixed>> $turns
     * @param array{input: int, output: int, cache_read: int, cache_write: int, cost_usd: float, cost_source: string} $usage
     * @param array{valid: int, invalid: int} $citationStats
     */
    public function __construct(
        public readonly string $text,
        public readonly array $citations = [],
        public readonly array $toolCalls = [],
        public readonly array $turns = [],
        public readonly array $usage = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0, 'cost_usd' => 0.0, 'cost_source' => ''],
        public readonly ?int $ttftMs = null,
        public readonly int $durationMs = 0,
        public readonly string $model = '',
        public readonly ?string $error = null,
        public readonly ?string $handoff = null,
        public readonly bool $fellBack = false,
        public readonly array $citationStats = ['valid' => 0, 'invalid' => 0],
        public readonly ?Message $message = null,
        public readonly ?string $skipped = null,
        public readonly ?string $blocked = null,
    ) {
    }

    /** @param array<string, mixed> $changes */
    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
