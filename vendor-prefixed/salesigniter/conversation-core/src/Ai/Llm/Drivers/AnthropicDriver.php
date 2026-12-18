<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Drivers;

use Closure;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http\HttpStream;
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
 * Claude through the Messages API on plain HTTP (framework-free driver without an external SDK so the
 * WordPress plugin can bundle it): the knowledge as `search_result` blocks with native citations, one shared prefix
 * cached (`cache_ttl`), effort instead of a thinking budget, strict tools with `tool_choice` auto, raw assistant
 * blocks replayed unchanged on the same model (thinking signatures included), refusals passed on.
 */
final class AnthropicDriver implements LlmClient, Completes
{
    public const API_VERSION = '2023-06-01';

    /** @var list<array{doc_id: int, sections: list<int>, title: string, url: string}> search_result index → doc */
    private array $resultMap = [];

    /** @var Closure(): float */
    private readonly Closure $now;

    /** @param array<string, mixed> $modelConfig context, first_token_seconds */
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
        return 'anthropic:' . $this->model;
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(
            nativeCitations: true,
            promptCaching: 'explicit',
            midConversationSystem: str_starts_with($this->model, 'claude-opus'),
            contextWindow: is_numeric($this->modelConfig['context'] ?? null) ? (int) $this->modelConfig['context'] : 200000,
            tools: true,
            piiAllowed: (bool) ($this->modelConfig['pii_allowed'] ?? true),
        );
    }

    /** @return array<string, mixed> the Messages API body */
    public function body(ChatRequest $r, bool $stream = true): array
    {
        $this->resultMap = [];
        $blocks = [];
        $byDoc = [];
        foreach ($r->orderedKnowledge() as $k) {
            $byDoc[(int) (is_numeric($k['doc_id'] ?? null) ? $k['doc_id'] : 0)][] = $k;
        }
        foreach ($byDoc as $docId => $sections) {
            $title = ChatRequest::str($sections[0]['title'] ?? '');
            $url = ChatRequest::str($sections[0]['url'] ?? '');
            $label = ChatRequest::sourceLabel($sections[0]);
            $this->resultMap[] = ['doc_id' => $docId, 'sections' => array_map(static fn ($s): int => (int) (is_numeric($s['section'] ?? null) ? $s['section'] : 0), $sections), 'title' => $title, 'url' => $url];
            $shown = $title !== '' ? $title : 'Document ' . $docId;
            $blocks[] = [
                'type' => 'search_result',
                'source' => $url !== '' ? $url : 'doc:' . $docId,
                'title' => $label !== '' ? '[' . $label . '] ' . $shown : $shown,
                'content' => array_map(static function ($s): array {
                    $heading = ChatRequest::str($s['heading'] ?? '');

                    return ['type' => 'text', 'text' => ($heading !== '' ? $heading . "\n" : '') . trim(ChatRequest::str($s['text'] ?? ''))];
                }, $sections),
                'citations' => ['enabled' => true],
            ];
        }
        if ($blocks !== []) {
            $blocks[count($blocks) - 1]['cache_control'] = ['type' => 'ephemeral', 'ttl' => $this->provider->cacheTtl === '1h' ? '1h' : '5m'];
        }

        $messages = [];
        $first = true;
        $midSystem = $this->capabilities()->midConversationSystem;
        foreach ($r->messages as $m) {
            $role = ChatRequest::str($m['role'] ?? '');
            switch ($role) {
                case 'user':
                case 'event':
                    $text = $role === 'user' ? Prompts::neutralise(ChatRequest::str($m['text'] ?? '')) : ChatRequest::str($m['text'] ?? '');
                    if ($first) {
                        $lead = ($r->context !== '' ? $r->context . "\n\n" : '') . ($role === 'event' ? Prompts::appEvent($text) : $text);
                        $messages[] = ['role' => 'user', 'content' => array_merge($blocks, [['type' => 'text', 'text' => $lead]])];
                        $first = false;
                    } elseif ($role === 'event' && $midSystem) {
                        $messages[] = ['role' => 'system', 'content' => $text];
                    } else {
                        $messages[] = ['role' => 'user', 'content' => $role === 'event' ? Prompts::appEvent($text) : $text];
                    }
                    break;
                case 'assistant':
                    if (is_array($m['raw'] ?? null) && $m['raw'] !== [] && ($m['raw_model'] ?? null) === $this->id()) {
                        // stored as JSON and read back: an empty tool input must go out as an object again
                        $messages[] = ['role' => 'assistant', 'content' => array_map(
                            static fn ($b) => is_array($b) && ($b['type'] ?? '') === 'tool_use' ? ['input' => (object) (is_array($b['input'] ?? null) ? $b['input'] : [])] + $b : $b,
                            array_values($m['raw'])
                        )];
                    } else {
                        $content = [];
                        if (ChatRequest::str($m['text'] ?? '') !== '') {
                            $content[] = ['type' => 'text', 'text' => ChatRequest::str($m['text'])];
                        }
                        foreach (is_array($m['tool_calls'] ?? null) ? $m['tool_calls'] : [] as $c) {
                            $content[] = ['type' => 'tool_use', 'id' => ChatRequest::str($c['id'] ?? ''), 'name' => ChatRequest::str($c['name'] ?? ''), 'input' => (object) (is_array($c['input'] ?? null) ? $c['input'] : [])];
                        }
                        $messages[] = ['role' => 'assistant', 'content' => $content !== [] ? $content : [['type' => 'text', 'text' => '…']]];
                    }
                    break;
                case 'tool':
                    $block = ['type' => 'tool_result', 'tool_use_id' => ChatRequest::str($m['tool_call_id'] ?? ''), 'content' => Prompts::neutralise(ChatRequest::str($m['content'] ?? ''))];
                    $last = count($messages) - 1;
                    if ($last >= 0 && $messages[$last]['role'] === 'user' && is_array($messages[$last]['content'])
                        && (($messages[$last]['content'][0]['type'] ?? '') === 'tool_result')) {
                        $messages[$last]['content'][] = $block; // all results of one round in one user message
                    } else {
                        $messages[] = ['role' => 'user', 'content' => [$block]];
                    }
                    break;
            }
        }

        $body = [
            'model' => $this->model,
            'max_tokens' => $r->maxTokens,
            'system' => [['type' => 'text', 'text' => $r->hasSourceLabels() ? trim($r->system) . "\n\n" . Prompts::SOURCE_RULES : $r->system]],
            'messages' => $messages,
            'cache_control' => ['type' => 'ephemeral'], // automatic caching of the growing conversation tail
            'stream' => $stream,
        ];
        if ($r->effort !== null && $r->effort !== '') {
            $body['output_config'] = ['effort' => $r->effort];
        }
        if ($r->tools !== []) {
            $body['tools'] = array_map(static fn (array $t): array => ['name' => $t['name'], 'description' => $t['description'], 'input_schema' => $t['schema'], 'strict' => true], $r->tools);
            $body['tool_choice'] = ['type' => 'auto'];
        }

        return $body;
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return $this->provider->headers + [
            'Content-Type' => 'application/json',
            'x-api-key' => $this->provider->apiKey,
            'anthropic-version' => self::API_VERSION,
        ];
    }

    public function stream(ChatRequest $request): iterable
    {
        if ($this->provider->apiKey === '') {
            yield ChatEvent::error('Claude is not configured (no Anthropic API key).', false, 'config');

            return;
        }
        $started = ($this->now)();
        $limit = is_numeric($this->modelConfig['first_token_seconds'] ?? null) ? (float) $this->modelConfig['first_token_seconds'] : 0.0;
        try {
            $res = $this->http->post($this->provider->url() . '/v1/messages', $this->headers(), (string) json_encode($this->body($request), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } catch (HttpStreamException $e) {
            yield ChatEvent::error($e->timedOut ? 'Claude did not answer in time.' : 'Claude could not be reached.', true, $e->timedOut ? 'timeout' : 'provider');

            return;
        }
        if ($res->status() < 200 || $res->status() >= 300) {
            $msg = self::errorMessage(self::safeBody($res)) ?? 'HTTP ' . $res->status();
            yield ChatEvent::error('Claude refused the request: ' . $msg, in_array($res->status(), [408, 429, 500, 502, 503, 504, 529], true));

            return;
        }

        $blocks = [];
        $partial = [];
        $usage = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0];
        $stop = null;
        $buffer = '';
        $seenOutput = false;
        try {
            foreach ($res->chunks() as $chunk) {
                if (! $seenOutput && $limit > 0 && ($this->now)() - $started > $limit) {
                    $res->close();
                    yield ChatEvent::error('Claude was too slow to start answering.', true, 'slow');

                    return;
                }
                if ($chunk === '') {
                    continue;
                }
                $buffer .= $chunk;
                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $pos));
                    $buffer = substr($buffer, $pos + 1);
                    if (! str_starts_with($line, 'data:')) {
                        continue;
                    }
                    $e = json_decode(trim(substr($line, 5)), true);
                    if (! is_array($e)) {
                        continue;
                    }
                    $type = ChatRequest::str($e['type'] ?? '');
                    if ($type === 'error') {
                        $err = is_array($e['error'] ?? null) ? $e['error'] : [];
                        yield ChatEvent::error('Claude stopped: ' . mb_substr(ChatRequest::str($err['message'] ?? 'error'), 0, 300), ! $seenOutput || ChatRequest::str($err['type'] ?? '') === 'overloaded_error');

                        return;
                    }
                    if ($type === 'message_start') {
                        $msg = is_array($e['message'] ?? null) ? $e['message'] : [];
                        $this->addUsage($usage, is_array($msg['usage'] ?? null) ? $msg['usage'] : []);
                    } elseif ($type === 'content_block_start') {
                        $i = (int) ($e['index'] ?? 0);
                        $blocks[$i] = is_array($e['content_block'] ?? null) ? $e['content_block'] : ['type' => 'text', 'text' => ''];
                        if (($blocks[$i]['type'] ?? '') === 'tool_use') {
                            $partial[$i] = '';
                            $seenOutput = true;
                        }
                    } elseif ($type === 'content_block_delta') {
                        $i = (int) ($e['index'] ?? 0);
                        $d = is_array($e['delta'] ?? null) ? $e['delta'] : [];
                        $blocks[$i] ??= ['type' => 'text', 'text' => ''];
                        switch ($d['type'] ?? '') {
                            case 'text_delta':
                                $t = ChatRequest::str($d['text'] ?? '');
                                $blocks[$i]['text'] = ChatRequest::str($blocks[$i]['text'] ?? '') . $t;
                                if ($t !== '') {
                                    $seenOutput = true;
                                    yield ChatEvent::text($t);
                                }
                                break;
                            case 'input_json_delta':
                                $partial[$i] = ($partial[$i] ?? '') . ChatRequest::str($d['partial_json'] ?? '');
                                break;
                            case 'citations_delta':
                                $citations = is_array($blocks[$i]['citations'] ?? null) ? $blocks[$i]['citations'] : [];
                                $citations[] = is_array($d['citation'] ?? null) ? $d['citation'] : [];
                                $blocks[$i]['citations'] = $citations;
                                break;
                            case 'thinking_delta':
                                $blocks[$i]['thinking'] = ChatRequest::str($blocks[$i]['thinking'] ?? '') . ChatRequest::str($d['thinking'] ?? '');
                                break;
                            case 'signature_delta':
                                $blocks[$i]['signature'] = ChatRequest::str($blocks[$i]['signature'] ?? '') . ChatRequest::str($d['signature'] ?? '');
                                break;
                        }
                    } elseif ($type === 'content_block_stop') {
                        $i = (int) ($e['index'] ?? 0);
                        if (isset($partial[$i], $blocks[$i])) {
                            $input = json_decode($partial[$i] !== '' ? $partial[$i] : '{}', true);
                            $blocks[$i]['input'] = is_array($input) ? $input : ['_invalid_json' => $partial[$i]];
                        }
                    } elseif ($type === 'message_delta') {
                        $d = is_array($e['delta'] ?? null) ? $e['delta'] : [];
                        if (isset($d['stop_reason']) && is_string($d['stop_reason'])) {
                            $stop = $d['stop_reason'];
                        }
                        $u = is_array($e['usage'] ?? null) ? $e['usage'] : [];
                        if (isset($u['output_tokens'])) {
                            $usage['output'] = (int) $u['output_tokens'];
                        }
                    }
                }
            }
        } catch (HttpStreamException $e) {
            // @phpstan-ignore booleanNot.alwaysTrue (set inside the loop before the stream can break)
            yield ChatEvent::error($e->timedOut ? 'Claude did not finish in time.' : 'The connection to Claude broke.', ! $seenOutput, $e->timedOut ? 'timeout' : 'provider');

            return;
        }

        ksort($blocks);
        $raw = [];
        $citations = [];
        foreach ($blocks as $block) {
            if (($block['type'] ?? '') === 'tool_use') {
                $block['input'] = is_array($block['input'] ?? null) ? $block['input'] : [];
                yield ChatEvent::toolCall(ChatRequest::str($block['id'] ?? ''), ChatRequest::str($block['name'] ?? ''), $block['input']);
                $block['input'] = (object) $block['input'];
            }
            if (($block['type'] ?? '') === 'text') {
                foreach (is_array($block['citations'] ?? null) ? $block['citations'] : [] as $c) {
                    if (! is_array($c) || ($c['type'] ?? '') !== 'search_result_location') {
                        continue;
                    }
                    $doc = $this->resultMap[(int) ($c['search_result_index'] ?? -1)] ?? null;
                    if ($doc !== null) {
                        $citations[] = ['doc_id' => $doc['doc_id'], 'section' => $doc['sections'][(int) ($c['start_block_index'] ?? 0)] ?? 0, 'title' => $doc['title'], 'url' => $doc['url'],
                            'cited_text' => mb_substr(ChatRequest::str($c['cited_text'] ?? ''), 0, 300)];
                    }
                }
            }
            $raw[] = $block;
        }
        $cost = $this->pricing->cost($this->model, $usage['input'], $usage['output'], $usage['cache_read'], $usage['cache_write'], $this->provider->cacheTtl);
        yield ChatEvent::usage($usage['input'], $usage['output'], $usage['cache_read'], $usage['cache_write'], $cost['total'] ?? null, $cost !== null ? Pricing::LABEL_LIST : Pricing::LABEL_UNKNOWN);
        yield ChatEvent::done(in_array($stop, ['end_turn', 'tool_use', 'max_tokens', 'refusal'], true) ? (string) $stop : 'end_turn', $raw, $citations);
    }

    /**
     * @param array{input: int, output: int, cache_read: int, cache_write: int} $usage
     * @param array<string, mixed> $u
     */
    private function addUsage(array &$usage, array $u): void
    {
        $usage['input'] += (int) ($u['input_tokens'] ?? 0);
        $usage['output'] += (int) ($u['output_tokens'] ?? 0);
        $usage['cache_read'] += (int) ($u['cache_read_input_tokens'] ?? 0);
        $usage['cache_write'] += (int) ($u['cache_creation_input_tokens'] ?? 0);
    }

    public function complete(string $system, string $user, ?array $jsonSchema = null, int $maxTokens = 4000): array
    {
        $empty = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0, 'cost_usd' => 0.0, 'cost_source' => ''];
        if ($this->provider->apiKey === '') {
            return ['text' => '', 'error' => 'Claude is not configured (no Anthropic API key).', 'usage' => $empty];
        }
        $body = ['model' => $this->model, 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $user]]];
        if ($jsonSchema !== null) {
            $body['output_config'] = ['format' => ['type' => 'json_schema', 'schema' => $jsonSchema]];
        }
        try {
            $res = $this->http->post($this->provider->url() . '/v1/messages', $this->headers(), (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $raw = $res->body();
        } catch (HttpStreamException) {
            return ['text' => '', 'error' => 'Claude could not be reached.', 'usage' => $empty];
        }
        $j = json_decode($raw, true);
        $j = is_array($j) ? $j : [];
        if ($res->status() < 200 || $res->status() >= 300) {
            return ['text' => '', 'error' => self::errorMessage($raw) ?? 'HTTP ' . $res->status(), 'usage' => $empty];
        }
        $text = '';
        foreach (is_array($j['content'] ?? null) ? $j['content'] : [] as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $text .= ChatRequest::str($block['text'] ?? '');
            }
        }
        $usage = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0];
        $this->addUsage($usage, is_array($j['usage'] ?? null) ? $j['usage'] : []);
        $cost = $this->pricing->cost($this->model, $usage['input'], $usage['output'], $usage['cache_read'], $usage['cache_write']);

        return ['text' => $text, 'error' => null, 'usage' => $usage + ['cost_usd' => $cost['total'] ?? 0.0, 'cost_source' => $cost !== null ? Pricing::LABEL_LIST : Pricing::LABEL_UNKNOWN]];
    }

    private static function safeBody(HttpStream $res): string
    {
        try {
            return mb_substr($res->body(), 0, 4000);
        } catch (HttpStreamException) {
            return '';
        }
    }

    public static function errorMessage(string $body): ?string
    {
        $j = json_decode($body, true);
        $e = is_array($j) ? ($j['error'] ?? null) : null;
        $msg = is_array($e) ? ($e['message'] ?? null) : $e;

        return is_string($msg) && $msg !== '' ? mb_substr($msg, 0, 300) : null;
    }
}
