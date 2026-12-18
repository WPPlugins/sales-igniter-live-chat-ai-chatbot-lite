<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm;

/**
 * One model provider's connection: `openrouter`, `openai`, `google`, `anthropic` or `custom` (any OpenAI-compatible
 * URL). The key is only ever sent to `baseUrl`; it never appears in errors or logs.
 */
final class ProviderConfig
{
    public const DEFAULT_URLS = [
        'openrouter' => 'https://openrouter.ai/api/v1',
        'openai' => 'https://api.openai.com/v1',
        'google' => 'https://generativelanguage.googleapis.com/v1beta/openai',
        'anthropic' => 'https://api.anthropic.com',
    ];

    /** @param array<string, string> $headers extra headers */
    public function __construct(
        public readonly string $name,
        public readonly string $apiKey = '',
        public readonly string $baseUrl = '',
        public readonly string $appUrl = '',
        public readonly string $appName = 'Support',
        public readonly array $headers = [],
        public readonly string $cacheTtl = '5m',
    ) {
    }

    /** @param array<string, mixed> $a api_key, base_url, app_url, app_name, headers, cache_ttl */
    public static function fromArray(string $name, array $a): self
    {
        $str = static fn (string $k, string $d = ''): string => is_scalar($a[$k] ?? null) ? (string) $a[$k] : $d;
        $headers = [];
        foreach (is_array($a['headers'] ?? null) ? $a['headers'] : [] as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $headers[$k] = (string) $v;
            }
        }

        return new self($name, $str('api_key'), $str('base_url'), $str('app_url'), $str('app_name', 'Support'), $headers, $str('cache_ttl', '5m'));
    }

    public function url(): string
    {
        return rtrim($this->baseUrl !== '' ? $this->baseUrl : (self::DEFAULT_URLS[$this->name] ?? ''), '/');
    }
}
