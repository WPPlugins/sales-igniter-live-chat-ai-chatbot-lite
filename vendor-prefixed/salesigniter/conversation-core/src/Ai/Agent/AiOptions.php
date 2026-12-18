<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

use Closure;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmClient;

/** How `AiResponder` runs one turn. */
final class AiOptions
{
    public const BLOCKED_TEXT = "I'd rather not guess at that. I'll ask the team to confirm it for you.";

    /**
     * @param array<string, mixed> $toolAttributes passed to every tool in `ToolContext::$attributes`
     * @param list<int> $retryDelays
     * @param (Closure(int): void)|null $sleep
     * @param (Closure(string, TurnResult, PromptParts): ?string)|null $review checks the final text before it is saved;
     *        a reason blocks it: `$blockedText` is saved instead and the turn hands over with that reason
     *        (`AnswerReview::uncitedAmounts()` is one)
     * @param (Closure(string, TurnResult, PromptParts): string)|null $rewrite changes the final text before the review
     *        and the save (0.4.1; the platform's link guard, `Sources\LinkGuard::unlink`), so the stored message, the
     *        `done` event and the digest by email all carry the same text
     */
    public function __construct(
        public readonly ?LlmClient $fallback = null,
        public readonly string $agentName = 'AI assistant',
        public readonly bool $maskPii = true,
        public readonly int $maxToolRounds = 5,
        public readonly array $retryDelays = [2, 5],
        public readonly int $historyLimit = 60,
        public readonly array $toolAttributes = [],
        public readonly bool $eval = false,
        public readonly ?Closure $sleep = null,
        public readonly string $refusalText = AgentLoop::REFUSAL_TEXT,
        public readonly ?Closure $review = null,
        public readonly string $blockedText = self::BLOCKED_TEXT,
        public readonly ?Closure $rewrite = null,
    ) {
    }
}
