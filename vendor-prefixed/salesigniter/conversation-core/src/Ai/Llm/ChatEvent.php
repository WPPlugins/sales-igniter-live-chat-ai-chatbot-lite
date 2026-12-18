<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm;

/**
 * What a driver yields while streaming: text deltas, tool calls, usage, and one final "done".
 *   text:      ['text' => string]
 *   tool_call: ['id', 'name', 'input' => array, 'executed' => bool, 'result' => ?string]   executed = run by the provider side
 *   usage:     ['input' => int, 'output' => int, 'cache_read' => int, 'cache_write' => int, 'cost_usd' => ?float, 'cost_source' => string]
 *   done:      ['stop_reason' => end_turn|tool_use|max_tokens|refusal|error, 'raw' => ?array, 'citations' => list]
 *   error:     ['message' => string, 'retryable' => bool, 'kind' => string]   kind: provider | timeout | slow | config
 */
final class ChatEvent
{
    public const TEXT = 'text';
    public const TOOL_CALL = 'tool_call';
    public const USAGE = 'usage';
    public const DONE = 'done';
    public const ERROR = 'error';

    /** @param array<string, mixed> $data */
    public function __construct(public readonly string $type, public readonly array $data = [])
    {
    }

    public static function text(string $t): self
    {
        return new self(self::TEXT, ['text' => $t]);
    }

    /** @param array<string, mixed> $input */
    public static function toolCall(string $id, string $name, array $input, bool $executed = false, ?string $result = null): self
    {
        return new self(self::TOOL_CALL, ['id' => $id, 'name' => $name, 'input' => $input, 'executed' => $executed, 'result' => $result]);
    }

    public static function usage(int $input, int $output, int $cacheRead = 0, int $cacheWrite = 0, ?float $costUsd = null, string $costSource = ''): self
    {
        return new self(self::USAGE, ['input' => $input, 'output' => $output, 'cache_read' => $cacheRead, 'cache_write' => $cacheWrite, 'cost_usd' => $costUsd, 'cost_source' => $costSource]);
    }

    /**
     * @param list<array<string, mixed>>|null $raw the assistant's content blocks, for an exact replay on the same model
     * @param list<array<string, mixed>> $citations native citations
     */
    public static function done(string $stopReason, ?array $raw = null, array $citations = []): self
    {
        return new self(self::DONE, ['stop_reason' => $stopReason, 'raw' => $raw, 'citations' => $citations]);
    }

    public static function error(string $message, bool $retryable = false, string $kind = 'provider'): self
    {
        return new self(self::ERROR, ['message' => $message, 'retryable' => $retryable, 'kind' => $kind]);
    }

    public function str(string $key): string
    {
        $v = $this->data[$key] ?? '';

        return is_scalar($v) ? (string) $v : '';
    }

    public function int(string $key): int
    {
        $v = $this->data[$key] ?? 0;

        return is_numeric($v) ? (int) $v : 0;
    }
}
