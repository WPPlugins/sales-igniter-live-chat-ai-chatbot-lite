<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm;

use InvalidArgumentException;
use LogicException;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Drivers\AnthropicDriver;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Drivers\FakeDriver;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Drivers\OpenAiCompatibleDriver;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\HttpStreamer;

/**
 * "provider:model" → a driver (framework-free LLM factory). Swapping a model is a
 * settings change:
 *   openrouter:deepseek/deepseek-v4.1-flash   OpenRouter (default for the WordPress chat)
 *   anthropic:claude-haiku-5-5                the Anthropic API
 *   openai:gpt-5.6-luna                       OpenAI
 *   google:gemini-3.8-flash                   Google's OpenAI-compatible endpoint
 *   custom:my-model                           any OpenAI-compatible URL (providers.custom.base_url)
 *   fake:model                                the scripted FakeDriver (tests, dev sites)
 *
 * `$providers`: name => ['api_key', 'base_url', 'app_url', 'app_name', 'headers', 'cache_ttl'].
 * `$models`: "provider:model" => ['context', 'pii_allowed', 'provider' (OpenRouter routing), 'first_token_seconds', 'reasoning'].
 */
final class LlmFactory
{
    /** @var array<string, LlmClient> */
    private array $overrides = [];

    /**
     * @param array<string, array<string, mixed>> $providers
     * @param array<string, array<string, mixed>> $models
     */
    public function __construct(
        private readonly array $providers = [],
        private readonly array $models = [],
        private readonly ?HttpStreamer $http = null,
        private readonly Pricing $pricing = new Pricing(),
    ) {
    }

    /** Tests and evals: this id returns the given client. */
    public function fake(string $id, LlmClient $client): void
    {
        $this->overrides[$id] = $client;
    }

    /** @param array<string, mixed> $providerOverrides merged into the provider's settings for this one client */
    public function make(string $id, array $providerOverrides = []): LlmClient
    {
        if (isset($this->overrides[$id])) {
            return $this->overrides[$id];
        }
        [$provider, $model] = array_pad(explode(':', $id, 2), 2, '');
        if ($provider === '' || $model === '') {
            throw new InvalidArgumentException('A model id is provider:model, got [' . $id . '].');
        }
        if ($provider === 'fake') {
            return new FakeDriver(model: $id);
        }
        $settings = array_merge($this->providers[$provider] ?? [], array_filter($providerOverrides, static fn ($v): bool => $v !== null && $v !== ''));
        $config = ProviderConfig::fromArray($provider, $settings);
        $modelConfig = $this->models[$id] ?? [];
        if ($this->http === null) {
            throw new LogicException('An HttpStreamer must be configured.');
        }
        $http = $this->http;

        return match ($provider) {
            'anthropic' => new AnthropicDriver($model, $config, $http, $modelConfig, $this->pricing),
            'openrouter', 'openai', 'google', 'custom' => new OpenAiCompatibleDriver($model, $config, $http, $modelConfig, $this->pricing),
            default => throw new InvalidArgumentException('Unknown model provider [' . $provider . '].'),
        };
    }
}
