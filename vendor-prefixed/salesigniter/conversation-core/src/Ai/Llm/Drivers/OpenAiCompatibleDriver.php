<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Drivers;

use Closure;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http\HttpStreamException;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Capabilities;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatEvent;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatRequest;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Completes;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmClient;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Pricing;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Prompts;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ProviderConfig;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\HttpStreamer;

/**
 * Chat Completions with streaming, for OpenRouter, OpenAI, Google's OpenAI-compatible endpoint or any compatible URL
 * (framework-free driver). On OpenRouter it sends the routing preferences
 * (e.g. zero data retention), the conversation id as `session_id` (sticky routing, so implicit caches hit) and asks
 * for usage with cost; elsewhere the cost comes from the price table. Citations use our [[cite:DOC#SECTION]] markers.
 *
 * Model config: `context` (tokens), `pii_allowed`, `provider` (OpenRouter routing), `first_token_seconds` (give up
 * when no text or tool call arrived by then, as a retryable "slow" error, so the agent can fall back),
 * `reasoning` (send the effort; on by default for OpenRouter).
 */
final class OpenAiCompatibleDriver implements LlmClient, Completes
{
    /** @var Closure(): float */
    private readonly Closure $now;

    /** @param array<string, mixed> $modelConfig */
    public function __construct(
        private readonly string $model,
        private readonly ProviderConfig $provider,
        private readonly HttpStreamer $http,
        private readonly array $modelConfig = [],
        private readonly Pricing $pricing = new Pricing(),
        ?Closure $now = null,
    ) {
        $this->now = $now ?? static fn (): float => microtime(true);
    }

    public function id(): string
    {
        return $this->provider->name . ':' . $this->model;
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(
            nativeCitations: false,
            promptCaching: 'implicit',
            midConversationSystem: false,
            contextWindow: is_numeric($this->modelConfig['context'] ?? null) ? (int) $this->modelConfig['context'] : 128000,
            tools: true,
            piiAllowed: (bool) ($this->modelConfig['pii_allowed'] ?? false),
        );
    }

    private function isOpenRouter(): bool
    {
        return $this->provider->name === 'openrouter';
    }

    /** @return array<string, mixed> */
    public function body(ChatRequest $r, bool $stream = true): array
    {
        $system = trim($r->system) . "\n\n" . ($r->knowledge !== [] ? Prompts::CITATION_RULES . "\n\n" : '') . ($r->hasSourceLabels() ? Prompts::SOURCE_RULES . "\n\n" : '') . Prompts::APP_EVENT_RULES;
        if ($r->knowledge !== []) {
            $system .= "\n\n" . $r->knowledgeAsText();
        }
        $messages = [['role' => 'system', 'content' => $system]];
        $first = true;
        foreach ($r->messages as $m) {
            switch ($m['role'] ?? '') {
                case 'user':
                    $text = Prompts::neutralise(ChatRequest::str($m['text'] ?? ''));
                    $messages[] = ['role' => 'user', 'content' => $first && $r->context !== '' ? $r->context . "\n\n" . $text : $text];
                    $first = false;
                    break;
                case 'event':
                    $messages[] = ['role' => 'user', 'content' => ($first && $r->context !== '' ? $r->context . "\n\n" : '') . Prompts::appEvent(ChatRequest::str($m['text'] ?? ''))];
                    $first = false;
                    break;
                case 'assistant':
                    $text = ChatRequest::str($m['text'] ?? '');
                    $msg = ['role' => 'assistant', 'content' => $text !== '' ? $text : null];
                    $calls = is_array($m['tool_calls'] ?? null) ? $m['tool_calls'] : [];
                    if ($calls !== []) {
                        $msg['tool_calls'] = array_map(static fn ($c): array => [
                            'id' => ChatRequest::str($c['id'] ?? ''),
                            'type' => 'function',
                            'function' => [
                                'name' => ChatRequest::str($c['name'] ?? ''),
                                'arguments' => (string) json_encode((object) (is_array($c['input'] ?? null) ? $c['input'] : []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                            ],
                        ], array_values($calls));
                    }
                    if ($msg['content'] === null && $calls === []) {
                        $msg['content'] = '';
                    }
                    $messages[] = $msg;
                    break;
                case 'tool':
                    $messages[] = ['role' => 'tool', 'tool_call_id' => ChatRequest::str($m['tool_call_id'] ?? ''), 'content' => Prompts::neutralise(ChatRequest::str($m['content'] ?? ''))];
                    break;
            }
        }
        $body = [
            'model' => $this->model,
            'messages' => $messages,
            ($this->provider->name === 'openai' ? 'max_completion_tokens' : 'max_tokens') => $r->maxTokens,
            'stream' => $stream,
        ];
        if ($this->isOpenRouter()) {
            $body['usage'] = ['include' => true];
        } elseif ($stream) {
            $body['stream_options'] = ['include_usage' => true];
        }
        if ($r->tools !== []) {
            $body['tools'] = array_map(static fn (array $t): array => ['type' => 'function', 'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema']]], $r->tools);
            $body['tool_choice'] = 'auto';
        }
        if ($r->effort !== null && $r->effort !== '' && (bool) ($this->modelConfig['reasoning'] ?? $this->isOpenRouter())) {
            $body += $this->isOpenRouter() ? ['reasoning' => ['effort' => $r->effort, 'exclude' => true]] : ['reasoning_effort' => $r->effort];
        }
        if ($this->isOpenRouter()) {
            $routing = is_array($this->modelConfig['provider'] ?? null) ? $this->modelConfig['provider'] : [];
            if ($r->tools !== []) {
                $routing['require_parameters'] = true;
            }
            if ($routing !== []) {
                $body['provider'] = $routing;
            }
            if ($r->conversationKey !== null && $r->conversationKey !== '') {
                $body['session_id'] = mb_substr($r->conversationKey, 0, 128);
            }
        }

        return $body;
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        $h = ['Content-Type' => 'application/json', 'Accept' => 'text/event-stream, application/json'];
        if ($this->provider->apiKey !== '') {
            $h['Authorization'] = 'Bearer ' . $this->provider->apiKey;
        }
        if ($this->isOpenRouter()) {
            $h['HTTP-Referer'] = $this->provider->appUrl;
            $h['X-Title'] = $this->provider->appName;
        }

        return $this->provider->headers + $h;
    }

    public function stream(ChatRequest $request): iterable
    {
        if ($this->provider->url() === '' || ($this->provider->apiKey === '' && $this->provider->name !== 'custom')) {
            yield ChatEvent::error('The model provider is not configured (' . $this->provider->name . ').', false, 'config');

            return;
        }
        $started = ($this->now)();
        $limit = is_numeric($this->modelConfig['first_token_seconds'] ?? null) ? (float) $this->modelConfig['first_token_seconds'] : 0.0;
        try {
            $res = $this->http->post($this->provider->url() . '/chat/completions', $this->headers(), (string) json_encode($this->body($request), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } catch (HttpStreamException $e) {
            yield ChatEvent::error($e->timedOut ? 'The model provider did not answer in time.' : 'The model provider could not be reached.', true, $e->timedOut ? 'timeout' : 'provider');

            return;
        }
        if ($res->status() < 200 || $res->status() >= 300) {
            $msg = self::errorMessage(self::safeBody($res)) ?? 'HTTP ' . $res->status();
            yield ChatEvent::error('The model provider refused the request: ' . $msg, $res->status() >= 500 || $res->status() === 429 || $res->status() === 408);

            return;
        }

        $buffer = '';
        $calls = [];
        $finish = null;
        $usage = null;
        $seenOutput = false;
        try {
            foreach ($res->chunks() as $chunk) {
                if (! $seenOutput && $limit > 0 && ($this->now)() - $started > $limit) {
                    $res->close();
                    yield ChatEvent::error('The model was too slow to start answering.', true, 'slow');

                    return;
                }
                if ($chunk === '') {
                    continue;
                }
                $buffer .= $chunk;
                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $pos));
                    $buffer = substr($buffer, $pos + 1);
                    foreach ($this->handleLine($line, $calls, $finish, $usage) as $ev) {
                        $seenOutput = $seenOutput || $ev->type === ChatEvent::TEXT || $calls !== [];
                        yield $ev;
                    }
                    $seenOutput = $seenOutput || $calls !== [];
                }
            }
        } catch (HttpStreamException $e) {
            // @phpstan-ignore booleanNot.alwaysTrue (set inside the loop before the stream can break)
            yield ChatEvent::error($e->timedOut ? 'The model provider did not finish in time.' : 'The connection to the model provider broke.', ! $seenOutput, $e->timedOut ? 'timeout' : 'provider');

            return;
        }
        foreach ($this->handleLine(trim($buffer), $calls, $finish, $usage) as $ev) {
            yield $ev;
        }
        if ($finish === 'error') {
            return;
        }
        ksort($calls);
        foreach ($calls as $c) {
            $input = json_decode($c['arguments'] !== '' ? $c['arguments'] : '{}', true);
            yield ChatEvent::toolCall($c['id'] !== '' ? $c['id'] : 'call_' . bin2hex(random_bytes(4)), $c['name'], is_array($input) ? $input : ['_invalid_json' => $c['arguments']]);
        }
        if ($usage !== null) {
            yield $this->usageEvent($usage);
        }
        $stop = match ($finish) {
            'tool_calls' => 'tool_use',
            'length' => 'max_tokens',
            'content_filter' => 'refusal',
            default => $calls !== [] ? 'tool_use' : 'end_turn',
        };
        yield ChatEvent::done($stop);
    }

    /** @param array<mixed> $usage */
    private function usageEvent(array $usage): ChatEvent
    {
        $details = is_array($usage['prompt_tokens_details'] ?? null) ? $usage['prompt_tokens_details'] : [];
        $cached = (int) ($details['cached_tokens'] ?? 0);
        $write = (int) ($details['cache_write_tokens'] ?? 0);
        $prompt = (int) ($usage['prompt_tokens'] ?? 0);
        $output = (int) ($usage['completion_tokens'] ?? 0);
        $input = max(0, $prompt - $cached - $write);
        if (isset($usage['cost']) && is_numeric($usage['cost'])) {
            return ChatEvent::usage($input, $output, $cached, $write, (float) $usage['cost'], Pricing::LABEL_OPENROUTER);
        }
        $cost = $this->pricing->cost($this->model, $input, $output, $cached, $write);

        return ChatEvent::usage($input, $output, $cached, $write, $cost['total'] ?? null, $cost !== null ? Pricing::LABEL_LIST : Pricing::LABEL_UNKNOWN);
    }

    /**
     * @param array<int, array{id: string, name: string, arguments: string}> $calls
     * @param array<mixed>|null $usage
     * @param-out array<int, array{id: string, name: string, arguments: string}> $calls
     * @param-out array<mixed>|null $usage
     * @return list<ChatEvent>
     */
    private function handleLine(string $line, array &$calls, ?string &$finish, ?array &$usage): array
    {
        if ($line === '' || str_starts_with($line, ':') || ! str_starts_with($line, 'data:')) {
            return [];
        }
        $data = trim(substr($line, 5));
        if ($data === '[DONE]') {
            return [];
        }
        $j = json_decode($data, true);
        if (! is_array($j)) {
            return [];
        }
        if (isset($j['error'])) {
            $finish = 'error';
            $msg = is_array($j['error']) ? ChatRequest::str($j['error']['message'] ?? 'error') : ChatRequest::str($j['error']);

            return [ChatEvent::error('The model provider stopped: ' . mb_substr($msg, 0, 300), true)];
        }
        if (isset($j['usage']) && is_array($j['usage'])) {
            $usage = $j['usage'];
        }
        $out = [];
        foreach (is_array($j['choices'] ?? null) ? $j['choices'] : [] as $choice) {
            if (! is_array($choice)) {
                continue;
            }
            $delta = is_array($choice['delta'] ?? null) ? $choice['delta'] : [];
            if (isset($delta['content']) && is_string($delta['content']) && $delta['content'] !== '') {
                $out[] = ChatEvent::text($delta['content']);
            }
            foreach (is_array($delta['tool_calls'] ?? null) ? $delta['tool_calls'] : [] as $tc) {
                if (! is_array($tc)) {
                    continue;
                }
                $i = (int) ($tc['index'] ?? 0);
                $calls[$i] ??= ['id' => '', 'name' => '', 'arguments' => ''];
                if (isset($tc['id']) && is_string($tc['id']) && $tc['id'] !== '') {
                    $calls[$i]['id'] = $tc['id'];
                }
                $fn = is_array($tc['function'] ?? null) ? $tc['function'] : [];
                if (isset($fn['name']) && is_string($fn['name'])) {
                    $calls[$i]['name'] .= $fn['name'];
                }
                if (isset($fn['arguments']) && is_string($fn['arguments'])) {
                    $calls[$i]['arguments'] .= $fn['arguments'];
                }
            }
            if (isset($choice['finish_reason']) && is_string($choice['finish_reason']) && $choice['finish_reason'] !== '') {
                $finish = $choice['finish_reason'];
            }
        }

        return $out;
    }

    public function complete(string $system, string $user, ?array $jsonSchema = null, int $maxTokens = 4000): array
    {
        $empty = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0, 'cost_usd' => 0.0, 'cost_source' => ''];
        if ($this->provider->url() === '' || ($this->provider->apiKey === '' && $this->provider->name !== 'custom')) {
            return ['text' => '', 'error' => 'The model provider is not configured (' . $this->provider->name . ').', 'usage' => $empty];
        }
        $body = [
            'model' => $this->model,
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
            ($this->provider->name === 'openai' ? 'max_completion_tokens' : 'max_tokens') => $maxTokens,
            'stream' => false,
        ];
        if ($this->isOpenRouter()) {
            $body['usage'] = ['include' => true];
            if (is_array($this->modelConfig['provider'] ?? null) && $this->modelConfig['provider'] !== []) {
                $body['provider'] = $this->modelConfig['provider'];
            }
        }
        if ($jsonSchema !== null) {
            $body['response_format'] = ['type' => 'json_schema', 'json_schema' => ['name' => 'result', 'strict' => true, 'schema' => $jsonSchema]];
        }
        try {
            $res = $this->http->post($this->provider->url() . '/chat/completions', $this->headers(), (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $raw = $res->body();
        } catch (HttpStreamException $e) {
            return ['text' => '', 'error' => 'The model provider could not be reached.', 'usage' => $empty];
        }
        $j = json_decode($raw, true);
        $j = is_array($j) ? $j : [];
        $ok = $res->status() >= 200 && $res->status() < 300;
        $usage = $empty;
        if (is_array($j['usage'] ?? null)) {
            $ev = $this->usageEvent($j['usage']);
            $usage = ['input' => $ev->int('input'), 'output' => $ev->int('output'), 'cache_read' => $ev->int('cache_read'), 'cache_write' => $ev->int('cache_write'),
                'cost_usd' => (float) ($ev->data['cost_usd'] ?? 0), 'cost_source' => $ev->str('cost_source')];
        }
        $choices = is_array($j['choices'] ?? null) ? $j['choices'] : [];
        $first = is_array($choices[0] ?? null) ? $choices[0] : [];
        $message = is_array($first['message'] ?? null) ? $first['message'] : [];

        return [
            'text' => ChatRequest::str($message['content'] ?? ''),
            'error' => $ok ? null : (self::errorMessage($raw) ?? 'HTTP ' . $res->status()),
            'usage' => $usage,
        ];
    }

    private static function safeBody(\Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http\HttpStream $res): string
    {
        try {
            return mb_substr($res->body(), 0, 4000);
        } catch (HttpStreamException) {
            return '';
        }
    }

    /** `{"error": {"message": …}}` (OpenRouter, OpenAI) or `{"error": "…"}` (a proxy). */
    public static function errorMessage(string $body): ?string
    {
        $j = json_decode($body, true);
        $e = is_array($j) ? ($j['error'] ?? null) : null;
        $msg = is_array($e) ? ($e['message'] ?? null) : $e;

        return is_string($msg) && $msg !== '' ? mb_substr($msg, 0, 300) : null;
    }
}
