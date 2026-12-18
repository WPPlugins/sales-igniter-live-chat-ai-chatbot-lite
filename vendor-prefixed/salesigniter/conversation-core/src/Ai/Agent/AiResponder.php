<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

use Silc\Vendor\Psr\Log\LoggerInterface;
use Silc\Vendor\Psr\Log\NullLogger;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatRequest;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmClient;
use Silc\Vendor\SalesIgniter\ConversationCore\Conversations\ConversationService;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ConversationStore;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\TurnGuard;

/**
 * The AI's answer in a conversation (CORE-SPEC §1 item 6): checks the turn guard, builds the history from the stored
 * messages (personal data masked for models that may not see it), runs the loop, removes the markers (citations
 * become chips, `[[HANDOFF: …]]` becomes `TurnResult::$handoff`) and posts the answer through
 * `ConversationService::postFromAi()`, which checks the guard again: a person who took over mid-answer wins.
 * Continuity (digests by email) and realtime events follow from that post as for any message.
 *
 * An optional rewrite (`AiOptions::$rewrite`, the platform's link guard) changes the final text first.
 * An optional review (`AiOptions::$review`) sees the final text before it is saved and can block it; the visitor then
 * gets `AiOptions::$blockedText` and a hand-over, and the blocked text stays in the message meta for the team. Text
 * already streamed is replaced by the `done` event's text.
 *
 * The platform decides what a hand-over means (offer a person, `askForPerson`), shows a fallback line when the
 * turn failed with no text, and keeps its own budget and usage log from the returned usage.
 */
final class AiResponder
{
    public function __construct(
        private readonly ConversationService $conversations,
        private readonly ConversationStore $store,
        private readonly TurnGuard $guard = new TurnGuard(),
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly PiiMask $mask = new PiiMask(),
    ) {
    }

    /**
     * @param (callable(string, array<string, mixed>): void)|null $emit delta | status | error | done
     */
    public function respond(Conversation $conversation, LlmClient $client, PromptParts $prompt, ToolRegistry $tools = new ToolRegistry(), ?callable $emit = null, AiOptions $options = new AiOptions()): TurnResult
    {
        $emit ??= static function (string $event, array $data): void {
        };
        $fresh = $this->store->find($conversation->requireId()) ?? $conversation;
        if (! $this->guard->mayAiAnswer($fresh->state())) {
            return new TurnResult('', model: $client->id(), skipped: TurnResult::SKIPPED_NOT_AI);
        }
        [$result, $handoff, $blockedText] = $this->runTurn($fresh, $client, $prompt, $tools, $emit, $options);
        if (trim($result->text) === '') {
            if ($result->error !== null) {
                $emit('error', ['message' => $result->error]);
            }

            return $result;
        }

        $posted = $this->conversations->postFromAi($fresh, $result->text, [
            'model' => $result->model,
            'usage' => $result->usage,
            'cost_usd' => $result->usage['cost_usd'],
            'ttft_ms' => $result->ttftMs,
            'duration_ms' => $result->durationMs,
            'citations' => $result->citations,
            'tools' => array_map(static fn (array $t): string => $t['name'], $result->toolCalls),
            'tool_calls' => $result->toolCalls,
            'turns' => $result->turns,
            'handoff' => $handoff,
            'fell_back' => $result->fellBack ?: null,
            'error' => $result->error,
        ] + ($blockedText !== null ? ['blocked' => $result->blocked, 'blocked_text' => $blockedText] : []), $options->agentName);
        if ($posted === null) {
            $emit('error', ['message' => 'taken_over']);

            return $result->with(['skipped' => TurnResult::SKIPPED_DROPPED]);
        }
        $emit('done', [
            'seq' => $posted->message->seq,
            'text' => $result->text,
            'citations' => $result->citations,
            'tools' => array_map(static fn (array $t): string => $t['name'], $result->toolCalls),
            'handoff' => $handoff,
            'blocked' => $result->blocked !== null,
        ]);

        return $result->with(['message' => $posted->message]);
    }

    /**
     * A draft reply for a person to edit (Help Desk, 0.5): the same history, knowledge, tools, markers, rewrite and
     * review as an answer, but nothing is posted and the turn guard is not asked (the team asks for it, whoever
     * handles the conversation). The text comes back in the result; a hand-over marker comes back as `handoff`.
     *
     * @param (callable(string, array<string, mixed>): void)|null $emit delta | status | error
     */
    public function draft(Conversation $conversation, LlmClient $client, PromptParts $prompt, ToolRegistry $tools = new ToolRegistry(), ?callable $emit = null, AiOptions $options = new AiOptions()): TurnResult
    {
        $emit ??= static function (string $event, array $data): void {
        };
        $fresh = $this->store->find($conversation->requireId()) ?? $conversation;
        [$result] = $this->runTurn($fresh, $client, $prompt, $tools, $emit, $options);
        if (trim($result->text) === '' && $result->error !== null) {
            $emit('error', ['message' => $result->error]);
        }

        return $result;
    }

    /**
     * The loop, the markers, the rewrite and the review.
     *
     * @param callable(string, array<string, mixed>): void $emit
     * @return array{0: TurnResult, 1: ?string, 2: ?string} result, hand-over reason, blocked text
     */
    private function runTurn(Conversation $fresh, LlmClient $client, PromptParts $prompt, ToolRegistry $tools, callable $emit, AiOptions $options): array
    {
        $history = History::fromMessages($this->store->messages($fresh->requireId(), 0, 500), $options->historyLimit);
        $request = new ChatRequest(
            system: $prompt->system,
            knowledge: $prompt->knowledge,
            context: $prompt->context,
            messages: $history,
            tools: $tools->definitions(),
            effort: $prompt->effort,
            maxTokens: $prompt->maxTokens,
            conversationKey: $fresh->publicId,
            meta: ['conversation_id' => $fresh->requireId()],
        );
        $context = new ToolContext($fresh->requireId(), $fresh->publicId, $fresh->contactId, $options->toolAttributes, $options->eval);
        $loop = new AgentLoop($options->maxToolRounds, $options->retryDelays, $options->sleep, null, $options->refusalText);
        $result = $loop->run(
            $this->forModel($client, $options),
            $request,
            $tools,
            $context,
            $emit,
            $options->fallback !== null ? $this->forModel($options->fallback, $options) : null,
        );
        if ($result->fellBack) {
            $this->logger->notice('conversation-core: AI answer from the fallback model', ['conversation' => $fresh->publicId, 'model' => $result->model]);
        }

        [$text, $handoff] = Handoff::extract($result->text);
        $parsed = (new CitationMarkers($prompt->knowledge))->parse($text);
        $citations = array_merge($result->citations, $parsed['citations']);
        $result = $result->with([
            'text' => $parsed['text'],
            'citations' => $citations,
            'handoff' => $handoff,
            'citationStats' => ['valid' => $parsed['valid'] + count($result->citations), 'invalid' => $parsed['invalid']],
        ]);
        if ($options->rewrite !== null && trim($result->text) !== '') {
            $result = $result->with(['text' => ($options->rewrite)($result->text, $result, $prompt)]);
        }
        $blockedText = null;
        if ($options->review !== null && trim($result->text) !== '') {
            $reason = ($options->review)($result->text, $result, $prompt);
            if (is_string($reason) && trim($reason) !== '') {
                $this->logger->notice('conversation-core: AI answer blocked by the review', ['conversation' => $fresh->publicId, 'reason' => $reason]);
                $blockedText = $result->text;
                $handoff ??= $reason;
                $result = $result->with(['text' => $options->blockedText, 'citations' => [], 'handoff' => $handoff, 'blocked' => $reason]);
            }
        }

        return [$result, $handoff, $blockedText];
    }

    /**
     * The client as this turn may use it: personal data masked in the visitor's text unless the model may see it;
     * likely secrets (Secure details' scanner) masked for every model (0.5).
     */
    private function forModel(LlmClient $client, AiOptions $options): LlmClient
    {
        return $options->maskPii && ! $client->capabilities()->piiAllowed ? new MaskingClient($client, $this->mask) : new MaskingClient($client, $this->mask, secretsOnly: true);
    }
}
