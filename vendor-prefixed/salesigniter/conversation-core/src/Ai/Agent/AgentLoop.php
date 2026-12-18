<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

use Closure;
use Generator;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatEvent;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatRequest;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmClient;

/**
 * The AI turn loop: stream the model's answer (text deltas, a
 * status line per tool call), run the tools, loop at most `maxToolRounds` times, and return the text, tool log, raw
 * turns, usage and timing. It saves nothing: `AiResponder` does that through the conversation workflow.
 *
 * Failures: a retryable error before any output is retried (`retryDelays`, default 2 s then 5 s); a "slow" first
 * word, an exhausted retry or a non-retryable error moves to the fallback model when one is given. An error after
 * text keeps the text.
 */
final class AgentLoop
{
    public const REFUSAL_TEXT = "I can't help with that one here. Would you like me to ask the team?";

    /** @var Closure(int): void */
    private readonly Closure $sleep;

    /** @var Closure(): float */
    private readonly Closure $clock;

    /**
     * @param list<int> $retryDelays seconds to wait before each retry
     * @param (Closure(int): void)|null $sleep
     * @param (Closure(): float)|null $clock seconds, for timing
     */
    public function __construct(
        private readonly int $maxToolRounds = 5,
        private readonly array $retryDelays = [2, 5],
        ?Closure $sleep = null,
        ?Closure $clock = null,
        private readonly string $refusalText = self::REFUSAL_TEXT,
    ) {
        $this->sleep = $sleep ?? static function (int $seconds): void {
            sleep($seconds);
        };
        $this->clock = $clock ?? static fn (): float => microtime(true);
    }

    /**
     * @param (callable(string, array<string, mixed>): void)|null $emit delta | status | error
     */
    public function run(LlmClient $client, ChatRequest $request, ToolRegistry $tools, ToolContext $context, ?callable $emit = null, ?LlmClient $fallback = null): TurnResult
    {
        $emit ??= static function (string $event, array $data): void {
        };
        $started = ($this->clock)();
        if ($request->tools === []) {
            $request = $request->withTools($tools->definitions()); // the registry is what the model may call
        }
        $messages = $request->messages;
        $turns = [];
        $allText = '';
        $toolLog = [];
        $usage = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0, 'cost_usd' => 0.0, 'cost_source' => ''];
        $ttft = null;
        $nativeCitations = [];
        $error = null;
        $filter = new MarkerStreamFilter();
        $active = $client;
        $fellBack = false;

        for ($round = 0; $round <= $this->maxToolRounds; $round++) {
            $roundText = '';
            $calls = [];
            $stop = 'end_turn';
            $raw = null;
            foreach ($this->recovering($active, $fallback, $fellBack, $request->withMessages($messages)) as $ev) {
                switch ($ev->type) {
                    case ChatEvent::TEXT:
                        $ttft ??= (int) round((($this->clock)() - $started) * 1000);
                        $roundText .= $ev->str('text');
                        $visible = $filter->push($ev->str('text'));
                        if ($visible !== '') {
                            $emit('delta', ['text' => $visible]);
                        }
                        break;
                    case ChatEvent::TOOL_CALL:
                        $calls[] = $ev->data;
                        $emit('status', ['text' => $tools->statusLine($ev->str('name'))]);
                        break;
                    case ChatEvent::USAGE:
                        foreach (['input', 'output', 'cache_read', 'cache_write'] as $k) {
                            $usage[$k] += $ev->int($k);
                        }
                        $usage['cost_usd'] += is_numeric($ev->data['cost_usd'] ?? null) ? (float) $ev->data['cost_usd'] : 0.0;
                        $usage['cost_source'] = $ev->str('cost_source') !== '' ? $ev->str('cost_source') : $usage['cost_source'];
                        break;
                    case ChatEvent::DONE:
                        $stop = $ev->str('stop_reason');
                        $raw = is_array($ev->data['raw'] ?? null) ? $ev->data['raw'] : null;
                        $nativeCitations = array_merge($nativeCitations, is_array($ev->data['citations'] ?? null) ? array_values($ev->data['citations']) : []);
                        break;
                    case ChatEvent::ERROR:
                        $error = $ev->str('message');
                        break 2;
                }
            }
            $tail = $filter->flush();
            if ($tail !== '') {
                $emit('delta', ['text' => $tail]);
            }
            $allText .= ($allText !== '' && $roundText !== '' ? "\n\n" : '') . $roundText;
            if ($error !== null) {
                // a broken stream after some text: keep what arrived, run no tool calls from it
                if ($roundText !== '') {
                    $turns[] = ['role' => 'assistant', 'text' => $roundText, 'tool_calls' => [], 'raw' => null, 'raw_model' => $active->id()];
                }
                break;
            }

            if ($stop === 'refusal') {
                $allText = $allText !== '' ? $allText . "\n\n" . $this->refusalText : $this->refusalText;
                $emit('delta', ['text' => $this->refusalText]);
                break;
            }
            $pending = array_values(array_filter($calls, static fn (array $call): bool => ! ($call['executed'] ?? false)));
            foreach (array_filter($calls, static fn (array $call): bool => (bool) ($call['executed'] ?? false)) as $call) {
                $toolLog[] = ['name' => (string) $call['name'], 'input' => $call['input'] ?? [], 'result' => self::decode(is_string($call['result'] ?? null) ? $call['result'] : null)];
            }
            $assistant = [
                'role' => 'assistant',
                'text' => $roundText,
                'tool_calls' => array_map(static fn (array $call): array => ['id' => $call['id'], 'name' => $call['name'], 'input' => $call['input']], $pending),
                'raw' => $raw,
                'raw_model' => $active->id(),
            ];
            $turns[] = $assistant;
            if ($pending === []) {
                break;
            }
            $messages[] = $assistant;
            foreach ($pending as $call) {
                $name = is_string($call['name'] ?? null) ? $call['name'] : '';
                $input = is_array($call['input'] ?? null) ? $call['input'] : [];
                $result = $tools->run($name, $input, $context);
                $toolLog[] = ['name' => $name, 'input' => $input, 'result' => self::decode($result)];
                $toolMsg = ['role' => 'tool', 'tool_call_id' => $call['id'], 'name' => $name, 'content' => $result];
                $messages[] = $toolMsg;
                $turns[] = $toolMsg;
            }
            if ($round === $this->maxToolRounds) {
                $error = 'too_many_tool_rounds';
            }
        }

        return new TurnResult(
            text: $allText,
            citations: $nativeCitations,
            toolCalls: $toolLog,
            turns: $turns,
            usage: $usage,
            ttftMs: $ttft,
            durationMs: (int) round((($this->clock)() - $started) * 1000),
            model: $active->id(),
            error: $error,
            fellBack: $fellBack,
        );
    }

    /**
     * The provider's stream with retries and the fallback model. Events are passed on as they come once text or a
     * tool call arrived; before that they are held, so a failed attempt leaves no trace.
     *
     * @return Generator<int, ChatEvent>
     */
    private function recovering(LlmClient &$active, ?LlmClient $fallback, bool &$fellBack, ChatRequest $request): Generator
    {
        $attempt = 0;
        while (true) {
            $buffer = [];
            $failed = null;
            $output = false;
            foreach ($active->stream($request) as $ev) {
                if ($ev->type === ChatEvent::ERROR && ! $output) {
                    $failed = $ev;
                    break;
                }
                if ($ev->type === ChatEvent::TEXT || $ev->type === ChatEvent::TOOL_CALL) {
                    $output = true;
                    foreach ($buffer as $b) {
                        yield $b;
                    }
                    $buffer = [];
                    yield $ev;

                    continue;
                }
                $buffer[] = $ev;
            }
            if ($failed === null) {
                foreach ($buffer as $b) {
                    yield $b;
                }

                return;
            }
            $retryable = (bool) ($failed->data['retryable'] ?? false) && $failed->str('kind') !== 'slow';
            if ($retryable && $attempt < count($this->retryDelays)) {
                ($this->sleep)((int) $this->retryDelays[$attempt]);
                $attempt++;

                continue;
            }
            if ($fallback !== null && ! $fellBack) {
                $active = $fallback;
                $fellBack = true;
                $attempt = count($this->retryDelays); // the fallback gets one try

                continue;
            }
            yield $failed;

            return;
        }
    }

    private static function decode(?string $json): mixed
    {
        if ($json === null) {
            return null;
        }
        $v = json_decode($json, true);

        return $v ?? $json;
    }
}
