<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm;

/**
 * Cost of a model turn from a price table (USD per million tokens), for providers that don't report it (Anthropic,
 * OpenAI). OpenRouter reports the real cost with each response, which drivers use instead. The table comes from the
 * platform's settings, so prices are never hard-coded here:
 *   ['claude-haiku-5-5' => ['input' => 1.0, 'output' => 5.0, 'cache_read' => 0.1, 'cache_write_5m' => 1.25, 'cache_write_1h' => 2.0], …]
 */
final class Pricing
{
    public const LABEL_LIST = 'estimate (list price)';

    public const LABEL_OPENROUTER = 'OpenRouter';

    public const LABEL_UNKNOWN = 'unknown (no price for this model)';

    /** @param array<string, array<string, float|int>> $table */
    public function __construct(private readonly array $table = [])
    {
    }

    public static function key(string $model): string
    {
        $model = (string) preg_replace('/^[a-z-]+:/', '', $model);
        $model = (string) preg_replace('/^[a-z0-9-]+\//', '', $model); // anthropic/claude-… on OpenRouter

        return str_replace('.', '-', strtolower($model));
    }

    public function knows(string $model): bool
    {
        return isset($this->table[self::key($model)]);
    }

    /** @return array{input: float, output: float, cache_read: float, cache_write: float, total: float}|null USD; null when the model has no price */
    public function cost(string $model, int $input, int $output, int $cacheRead = 0, int $cacheWrite = 0, string $ttl = '5m'): ?array
    {
        $p = $this->table[self::key($model)] ?? null;
        if ($p === null) {
            return null;
        }
        $price = static fn (string $k, string ...$fallbacks): float => (float) ($p[$k] ?? (($fallbacks !== [] && isset($p[$fallbacks[0]])) ? $p[$fallbacks[0]] : 0));
        $write = $ttl === '1h' ? $price('cache_write_1h', 'cache_write') : $price('cache_write_5m', 'cache_write');
        $c = [
            'input' => $input * $price('input') / 1e6,
            'output' => $output * $price('output') / 1e6,
            'cache_read' => $cacheRead * $price('cache_read') / 1e6,
            'cache_write' => $cacheWrite * $write / 1e6,
        ];
        $c['total'] = array_sum($c);

        return $c;
    }
}
