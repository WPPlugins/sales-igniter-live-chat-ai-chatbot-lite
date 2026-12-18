<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Knowledge;

use Closure;
use Silc\Vendor\Psr\Log\LoggerInterface;
use Silc\Vendor\Psr\Log\NullLogger;

/**
 * Embeddings for the hybrid search (0.3): an OpenAI-compatible `/embeddings` endpoint (OpenRouter with
 * `voyageai/voyage-4-lite` by default on WordPress, OpenAI's `text-embedding-3-small`, or a compatible URL), in
 * batches of 96. The HTTP call is the platform's (`$post`, the `McpToolset` shape). Vectors come back packed
 * (`Vectors::pack`). A failed call returns null and the search runs on keywords only.
 *
 * Tests give `$fake`: a callable(list<string> $texts, string $inputType): list<list<float>>.
 *
 * `$dimensions` (0.4) asks for shorter vectors (voyage-4-lite gives 512 numbers at the same price; storage only:
 * the K0 spike kept the 1,024-number top 8 only 86.5% of the time, so 1,024 stays the default). The stored model
 * name then carries the size ("voyageai/voyage-4-lite@512"), so vectors of different sizes never mix.
 */
final class Embedder
{
    public const BATCH = 96;

    /**
     * @param (Closure(string, array<string, string>, string): array{status: int, body: string})|null $post
     * @param (Closure(array{input: int, cost_usd: float, cost_source: string, duration_ms: int, model: string}): void)|null $onUsage
     *        called once per batch (the platform's AI usage log)
     * @param (Closure(list<string>, string): list<list<float>>)|null $fake
     * @param array<string, string> $headers sent with every call (e.g. OpenRouter's HTTP-Referer and X-Title)
     */
    public function __construct(
        private readonly string $url,
        private readonly string $key,
        private readonly string $model,
        private readonly ?Closure $post = null,
        private readonly ?Closure $onUsage = null,
        private readonly ?Closure $fake = null,
        private readonly array $headers = [],
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ?int $dimensions = null,
    ) {
    }

    /** A test embedder: no HTTP, the given function makes the vectors. */
    public static function fake(Closure $fn, string $model = 'test-embedder'): self
    {
        return new self('', '', $model, null, null, $fn);
    }

    /**
     * OpenRouter (an `sk-or-…` key), OpenAI, or a compatible base URL, as the WordPress chat picks them.
     *
     * @param array<string, string> $headers
     */
    public static function openAiCompatible(string $baseUrl, string $key, string $model, Closure $post, ?Closure $onUsage = null, array $headers = [], ?LoggerInterface $logger = null, ?int $dimensions = null): self
    {
        return new self(rtrim($baseUrl, '/') . '/embeddings', $key, $model, $post, $onUsage, null, $headers, $logger ?? new NullLogger(), $dimensions !== null && $dimensions > 0 ? $dimensions : null);
    }

    /** The model name stored with each vector (vectors of different models or sizes never mix). */
    public function model(): string
    {
        return $this->dimensions !== null ? $this->model . '@' . $this->dimensions : $this->model;
    }

    /**
     * @param list<string> $texts
     * @param string $inputType `document` or `query` (sent to OpenRouter, which passes it to models that use it)
     * @return list<string>|null one packed vector per text, or null when the call failed
     */
    public function embed(array $texts, string $inputType = 'document'): ?array
    {
        if ($texts === []) {
            return [];
        }
        if ($this->fake !== null) {
            $vectors = ($this->fake)(array_values($texts), $inputType);

            return array_map(static fn (array $v): string => Vectors::pack($v), array_values($vectors));
        }
        if ($this->post === null) {
            return null;
        }
        $out = [];
        foreach (array_chunk($texts, self::BATCH) as $batch) {
            $started = microtime(true);
            $body = ['model' => $this->model, 'input' => array_map(static fn (string $t): string => mb_substr($t, 0, 8000), $batch)];
            if (str_contains($this->url, 'openrouter.ai')) {
                $body['input_type'] = $inputType;
            }
            if ($this->dimensions !== null) {
                $body['dimensions'] = $this->dimensions;
            }
            try {
                $response = ($this->post)($this->url, ['Authorization' => 'Bearer ' . $this->key, 'Content-Type' => 'application/json'] + $this->headers, (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            } catch (\Throwable $e) {
                $this->logger->warning('Embeddings call failed: ' . $e->getMessage());

                return null;
            }
            $json = json_decode($response['body'], true);
            if ($response['status'] !== 200 || ! is_array($json) || ! is_array($json['data'] ?? null) || count($json['data']) !== count($batch)) {
                $message = is_array($json) && is_array($json['error'] ?? null) ? (string) ($json['error']['message'] ?? '') : '';
                $this->logger->warning('Embeddings call failed: HTTP ' . $response['status'] . ($message !== '' ? ' ' . mb_substr($message, 0, 200) : ''));

                return null;
            }
            $data = $json['data'];
            usort($data, static fn (array $a, array $b): int => (int) ($a['index'] ?? 0) <=> (int) ($b['index'] ?? 0));
            foreach ($data as $row) {
                $out[] = Vectors::pack(is_array($row['embedding'] ?? null) ? $row['embedding'] : []);
            }
            if ($this->onUsage !== null) {
                $usage = is_array($json['usage'] ?? null) ? $json['usage'] : [];
                ($this->onUsage)([
                    'input' => (int) ($usage['prompt_tokens'] ?? $usage['total_tokens'] ?? 0),
                    'cost_usd' => (float) ($usage['cost'] ?? 0),
                    'cost_source' => isset($usage['cost']) ? 'provider' : 'unknown',
                    'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                    'model' => $this->model,
                ]);
            }
        }

        return $out;
    }
}
