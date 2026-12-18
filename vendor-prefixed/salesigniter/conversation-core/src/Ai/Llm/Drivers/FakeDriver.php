<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Drivers;

use Closure;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Capabilities;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatEvent;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatRequest;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Completes;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmClient;

/**
 * A scripted model for tests and dev sites (no network, no cost). Each call takes the next script: a list of
 * ChatEvents, or a closure(ChatRequest): list<ChatEvent>. With no script left it answers with `$fallback`
 * (a closure or "(no script)"). Requests are recorded for assertions.
 */
final class FakeDriver implements LlmClient, Completes
{
    /** @var list<ChatRequest> */
    public array $requests = [];

    /** @var list<string|Closure(string, string): string> scripted completions */
    public array $completions = [];

    /**
     * @param list<list<ChatEvent>|Closure(ChatRequest): list<ChatEvent>> $scripts
     * @param (Closure(ChatRequest): list<ChatEvent>)|null $fallback
     */
    public function __construct(
        private array $scripts = [],
        private readonly string $model = 'fake:model',
        private readonly bool $nativeCitations = false,
        private readonly ?Closure $fallback = null,
        private readonly bool $piiAllowed = true,
    ) {
    }

    /** @param list<ChatEvent>|Closure(ChatRequest): list<ChatEvent> $script */
    public function push(array|Closure $script): self
    {
        $this->scripts[] = $script;

        return $this;
    }

    public function id(): string
    {
        return str_contains($this->model, ':') ? $this->model : 'fake:' . $this->model;
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(nativeCitations: $this->nativeCitations, promptCaching: 'none', contextWindow: 1000000, piiAllowed: $this->piiAllowed);
    }

    public function stream(ChatRequest $request): iterable
    {
        $this->requests[] = $request;
        $script = array_shift($this->scripts) ?? $this->fallback ?? self::say('(no script)');
        $events = $script instanceof Closure ? $script($request) : $script;
        foreach ($events as $e) {
            yield $e;
        }
    }

    /**
     * Text split into small deltas, then usage and done.
     *
     * @param array{0: int, 1: int, 2: int, 3: int} $usage
     * @return list<ChatEvent>
     */
    public static function say(string $text, array $usage = [100, 20, 0, 0], ?float $cost = 0.0001): array
    {
        $out = array_map(static fn (string $chunk): ChatEvent => ChatEvent::text($chunk), $text === '' ? [] : mb_str_split($text, 12));
        $out[] = ChatEvent::usage($usage[0], $usage[1], $usage[2], $usage[3], $cost, 'fake');
        $out[] = ChatEvent::done('end_turn');

        return $out;
    }

    /**
     * @param array<string, mixed> $input
     * @return list<ChatEvent>
     */
    public static function callTool(string $name, array $input, string $id = 'call_1', string $text = ''): array
    {
        $out = $text !== '' ? [ChatEvent::text($text)] : [];

        return array_merge($out, [ChatEvent::toolCall($id, $name, $input), ChatEvent::usage(100, 10, 0, 0, 0.0001, 'fake'), ChatEvent::done('tool_use')]);
    }

    public function complete(string $system, string $user, ?array $jsonSchema = null, int $maxTokens = 4000): array
    {
        $next = array_shift($this->completions) ?? '{}';

        return [
            'text' => $next instanceof Closure ? $next($system, $user) : $next,
            'error' => null,
            'usage' => ['input' => 1000, 'output' => 100, 'cache_read' => 0, 'cache_write' => 0, 'cost_usd' => 0.001, 'cost_source' => 'fake'],
        ];
    }
}
