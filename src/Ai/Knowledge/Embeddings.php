<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use SalesIgniter\LiveChat\Plugin;
use SalesIgniter\LiveChat\Support\WpLogger;
use Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\Embedder;
use Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\Vectors;

/**
 * Embeddings for the hybrid search (PLAN §8.2): `voyageai/voyage-4-lite` through OpenRouter by default, or OpenAI's
 * `text-embedding-3-small` with an OpenAI key, or the compatible URL. Without any of those the search is keyword-only.
 * Vectors are stored normalised as packed little-endian float32, so a dot product is the cosine.
 *
 * Tests and dev sites swap the HTTP call with the `silc_ai_embedder` filter: a callable(list<string> $texts, string
 * $inputType): list<list<float>>.
 */
final class Embeddings
{
    public const BATCH = 96;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** @return array{url: string, key: string, model: string}|null where embeddings come from, or null for none */
    public function endpoint(): ?array
    {
        $settings = $this->plugin->settings();
        $model = trim($settings->string('ai.embed_model'));
        if ($model === '') {
            return null;
        }
        $secrets = $this->plugin->secrets();
        $openrouter = (string) $secrets->get('ai.openrouter_key');
        if ($openrouter !== '') {
            return ['url' => 'https://openrouter.ai/api/v1/embeddings', 'key' => $openrouter, 'model' => $model];
        }
        $openai = (string) $secrets->get('ai.openai_key');
        if ($openai !== '') {
            return ['url' => 'https://api.openai.com/v1/embeddings', 'key' => $openai, 'model' => str_contains($model, '/') ? 'text-embedding-3-small' : $model];
        }
        $base = trim($settings->string('ai.base_url'));
        $compatible = (string) $secrets->get('ai.compatible_key');
        if ($settings->string('ai.provider') === 'compatible' && $base !== '') {
            return ['url' => rtrim($base, '/') . '/embeddings', 'key' => $compatible, 'model' => $model];
        }

        return null;
    }

    public function available(): bool
    {
        return has_filter('silc_ai_embedder') !== false || $this->endpoint() !== null;
    }

    /** The model name stored with each vector (vectors of different models never mix). */
    public function model(): string
    {
        if (has_filter('silc_ai_embedder') !== false) {
            return 'test-embedder';
        }

        return $this->endpoint()['model'] ?? '';
    }

    /**
     * The core's embedder for this site's endpoint (1.2.0: the core's `Indexer` and `HybridRetriever` embed through
     * it), or null when embeddings are off. Each call is logged in the AI usage log (purpose `embed`), against the
     * conversation when one is given. The `silc_ai_embedder` filter gives a test embedder.
     */
    public function core(?int $conversationId = null): ?Embedder
    {
        $custom = apply_filters('silc_ai_embedder', null);
        if (is_callable($custom)) {
            return Embedder::fake(static function (array $texts, string $inputType) use ($custom): array {
                $vectors = $custom($texts, $inputType);

                return is_array($vectors) ? array_values(array_map(static fn ($v): array => is_array($v) ? array_values($v) : [], $vectors)) : [];
            }, 'test-embedder');
        }
        $endpoint = $this->endpoint();
        if ($endpoint === null) {
            return null;
        }
        $send = static function (string $url, array $headers, string $body): array {
            $response = wp_remote_post($url, ['timeout' => 60, 'headers' => $headers, 'body' => $body]);
            if (is_wp_error($response)) {
                throw new \RuntimeException($response->get_error_message()); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed as HTML
            }

            return ['status' => (int) wp_remote_retrieve_response_code($response), 'body' => (string) wp_remote_retrieve_body($response)];
        };
        $post = static fn (string $url, array $headers, string $body): array => self::cached($send, $url, $headers, $body);
        $usage = $this->plugin->ai()->usage();
        $openrouter = str_contains($endpoint['url'], 'openrouter.ai');
        $onUsage = static function (array $u) use ($usage, $conversationId, $openrouter): void {
            $usage->log(
                purpose: 'embed',
                model: (string) $u['model'],
                usage: ['input' => (int) $u['input'], 'output' => 0, 'cache_read' => 0, 'cost_usd' => (float) $u['cost_usd'], 'cost_source' => $u['cost_source'] === 'provider' ? ($openrouter ? 'OpenRouter' : 'provider') : 'unknown'],
                conversationId: $conversationId,
                durationMs: (int) $u['duration_ms'],
            );
        };

        return Embedder::openAiCompatible(
            (string) preg_replace('#/embeddings$#', '', $endpoint['url']),
            $endpoint['key'],
            $endpoint['model'],
            $post,
            $onUsage,
            ['HTTP-Referer' => home_url('/'), 'X-Title' => wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES)],
            new WpLogger(),
        );
    }

    /** How long a question's vector is kept (seconds): a retry, the minute tick and a repeated question reuse it. */
    public const QUERY_TTL = 600;

    /**
     * The embedding call with a short memory for questions (1.0.8, Live Chat speed audit): a question's vector is
     * kept for ten minutes, so the same question embedded again (the answer retried by the minute tick, a visitor who
     * asks twice, the follow-up search after `warm()`) costs no call. Only OpenRouter question calls (the ones that name
     * `input_type` query); documents are never kept. A call that asks for several texts is answered from the memory only
     * when every text is in it.
     *
     * @param callable(string, array<string, string>, string): array{status: int, body: string} $send
     * @param array<string, string> $headers
     * @return array{status: int, body: string}
     */
    public static function cached(callable $send, string $url, array $headers, string $body): array
    {
        $json = json_decode($body, true);
        $texts = is_array($json) && ($json['input_type'] ?? '') === 'query' && is_array($json['input'] ?? null) ? array_values($json['input']) : [];
        if ($texts === [] || count($texts) > 4 || array_filter($texts, static fn ($t): bool => ! is_string($t)) !== []) {
            return $send($url, $headers, $body);
        }
        $model = (string) ($json['model'] ?? '') . '@' . (string) ($json['dimensions'] ?? '');
        $found = [];
        foreach ($texts as $i => $text) {
            $vector = get_transient(self::queryKey($model, $text));
            if (! is_array($vector) || $vector === []) {
                $found = [];
                break;
            }
            $found[] = ['index' => $i, 'embedding' => $vector];
        }
        if (count($found) === count($texts)) {
            return ['status' => 200, 'body' => (string) wp_json_encode(['data' => $found, 'usage' => ['prompt_tokens' => 0, 'cost' => 0]])];
        }
        $response = $send($url, $headers, $body);
        if ($response['status'] === 200) {
            $answer = json_decode($response['body'], true);
            $rows = is_array($answer) && is_array($answer['data'] ?? null) ? $answer['data'] : [];
            if (count($rows) === count($texts)) {
                usort($rows, static fn (array $a, array $b): int => (int) ($a['index'] ?? 0) <=> (int) ($b['index'] ?? 0));
                foreach ($texts as $i => $text) {
                    $vector = $rows[$i]['embedding'] ?? null;
                    if (is_array($vector) && $vector !== []) {
                        set_transient(self::queryKey($model, $text), $vector, self::QUERY_TTL);
                    }
                }
            }
        }

        return $response;
    }

    private static function queryKey(string $model, string $text): string
    {
        return 'silc_qv_' . md5($model . '|' . $text);
    }

    /**
     * Embeds the questions a search is about to ask in one call, so each search after it finds its vector in the
     * memory (a short follow-up is searched twice, and the two used to be two calls one after the other).
     *
     * @param list<string> $texts the texts exactly as the search will send them
     */
    public function warm(array $texts, ?int $conversationId = null): void
    {
        $texts = array_values(array_unique(array_filter($texts, static fn ($t): bool => is_string($t) && $t !== '')));
        if (count($texts) > 1 && count($texts) <= 4) {
            $this->core($conversationId)?->embed($texts, 'query');
        }
    }

    /**
     * @param list<string> $texts
     * @return list<string>|null one packed vector per text, or null when embeddings are off or the call failed
     */
    public function embed(array $texts, string $inputType = 'document', ?int $conversationId = null): ?array
    {
        if ($texts === []) {
            return [];
        }

        return $this->core($conversationId)?->embed($texts, $inputType);
    }

    /** @param array<int|float|string> $vector */
    public static function pack(array $vector): string
    {
        return Vectors::pack(array_map('floatval', array_values($vector)));
    }

    public static function dot(string $a, string $b): float
    {
        return Vectors::dot($a, $b);
    }
}
