<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmClient;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmFactory;

/**
 * The AI settings turned into the core's model clients (PLAN §8.1). Settings name a provider and model slugs; a
 * model may name another provider explicitly ("anthropic:claude-haiku-5-5"). OpenRouter calls never allow the
 * provider to train on the data, and with "Zero-data-retention hosts only" go to ZDR hosts only. The answer model
 * gives up after 8 seconds without a first word when a fallback is set.
 *
 * Prices (USD per million tokens) are only needed for providers that don't report the cost (Anthropic, OpenAI,
 * Google direct); OpenRouter reports the real cost. Add or correct them with `silc_ai_prices`.
 */
final class Models
{
    public const PRICES = [
        'deepseek-v4-1-flash' => ['input' => 0.30, 'output' => 1.20, 'cache_read' => 0.03],
        // 2026-12-15: the model replies and summaries use by default, OpenRouter price per million tokens
        'deepseek-v4-1-flash-1214' => ['input' => 0.018, 'output' => 0.38],
        'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50, 'cache_read' => 0.01, 'cache_write_5m' => 0.125, 'cache_write_1h' => 0.20],
        'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.20, 'cache_write_5m' => 2.50, 'cache_write_1h' => 4.00],
    ];

    public const FIRST_WORD_SECONDS = 8;

    private const PROVIDERS = ['openrouter' => 'openrouter', 'wordpress' => 'wordpress', 'anthropic' => 'anthropic', 'openai' => 'openai', 'google' => 'google', 'compatible' => 'custom', 'custom' => 'custom', 'fake' => 'fake'];

    private ?LlmFactory $factory = null;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function provider(): string
    {
        return self::PROVIDERS[$this->plugin->settings()->string('ai.provider')] ?? 'openrouter';
    }

    /**
     * A model's name for people: "openrouter:deepseek/deepseek-v4.1-flash" reads "DeepSeek V4.1 Flash" (DESIGN 1;
     * QA LC-QA-18). The id itself stays in the message details.
     */
    public static function label(string $id): string
    {
        if ($id === WordPressClient::ID) {
            return __('WordPress AI Client', 'sales-igniter-live-chat-ai-chatbot-lite');
        }
        $model = (string) preg_replace('/^[a-z]+:/', '', trim($id));
        $model = (string) preg_replace('/:[a-z]+$/', '', $model); // OpenRouter variants such as :free
        $slash = strrpos($model, '/');
        $model = $slash === false ? $model : substr($model, $slash + 1);
        if ($model === '') {
            return trim($id);
        }
        $brands = ['deepseek' => 'DeepSeek', 'gpt' => 'GPT', 'claude' => 'Claude', 'gemini' => 'Gemini', 'llama' => 'Llama',
            'qwen' => 'Qwen', 'mistral' => 'Mistral', 'grok' => 'Grok', 'kimi' => 'Kimi', 'glm' => 'GLM'];
        $words = [];
        foreach (preg_split('/[-_\s]+/', $model) ?: [] as $word) {
            $last = $words === [] ? null : $words[count($words) - 1];
            if ($last !== null && preg_match('/^\d{1,2}$/', $word) === 1 && preg_match('/^\d{1,2}$/', $last) === 1) {
                $words[count($words) - 1] = $last . '.' . $word; // claude-haiku-5-5 → 5.5
                continue;
            }
            $lower = strtolower($word);
            $words[] = $brands[$lower] ?? (preg_match('/^v\d/', $lower) === 1 ? 'V' . substr($word, 1) : ucfirst($word));
        }

        return implode(' ', $words);
    }

    /** "provider:model" for a model setting value. */
    public function id(string $model): string
    {
        $model = trim($model);
        if ($model === '') {
            return '';
        }
        if (preg_match('/^([a-z]+):(.+)$/', $model, $m) === 1 && isset(self::PROVIDERS[$m[1]])) {
            return self::PROVIDERS[$m[1]] . ':' . $m[2];
        }
        $provider = $this->provider();
        if ($provider === 'wordpress') {
            return WordPressClient::ID; // the owner's connector picks the model
        }
        if ($provider === 'anthropic' && str_starts_with($model, 'anthropic/')) {
            $model = str_replace('.', '-', substr($model, strlen('anthropic/'))); // an OpenRouter slug, used with the Anthropic API
        }

        return $provider . ':' . $model;
    }

    public function answerId(): string
    {
        return $this->id($this->plugin->settings()->string('ai.model'));
    }

    public function fallbackId(): string
    {
        $id = $this->id($this->plugin->settings()->string('ai.fallback_model'));

        return $id !== $this->answerId() ? $id : '';
    }

    /** Whether the provider of this model id has what it needs (a key, or the compatible URL). */
    public function ready(string $id): bool
    {
        [$provider] = explode(':', $id, 2) + [''];
        if ($provider === 'fake' || isset($this->testClients()[$id])) {
            return true;
        }
        if ($provider === 'wordpress') {
            return WordPressClient::configured();
        }
        $key = $this->key($provider);

        return $provider === 'custom' ? trim($this->plugin->settings()->string('ai.base_url')) !== '' : $key !== '';
    }

    public function client(string $id): LlmClient
    {
        if ($id === WordPressClient::ID && ! isset($this->testClients()[$id])) {
            return new WordPressClient();
        }

        return $this->factory()->make($id);
    }

    public function factory(): LlmFactory
    {
        if ($this->factory !== null) {
            return $this->factory;
        }
        $settings = $this->plugin->settings();
        $app = ['app_url' => home_url('/'), 'app_name' => wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES) . ' live chat'];
        $providers = [
            'openrouter' => ['api_key' => $this->key('openrouter')] + $app,
            'anthropic' => ['api_key' => $this->key('anthropic')] + $app,
            'openai' => ['api_key' => $this->key('openai')] + $app,
            'google' => ['api_key' => $this->key('google')] + $app,
            'custom' => ['api_key' => $this->key('custom'), 'base_url' => trim($settings->string('ai.base_url'))] + $app,
        ];
        $routing = $settings->bool('ai.zero_retention') ? ['zdr' => true, 'data_collection' => 'deny'] : ['data_collection' => 'deny'];
        $models = [];
        foreach (array_unique(array_filter((array) apply_filters('silc_ai_model_ids', [$this->answerId(), $this->fallbackId()]))) as $id) {
            $models[$id] = ['pii_allowed' => false, 'provider' => str_starts_with($id, 'openrouter:') ? $routing : []];
        }
        if ($this->fallbackId() !== '' && isset($models[$this->answerId()])) {
            $models[$this->answerId()]['first_token_seconds'] = self::FIRST_WORD_SECONDS;
        }
        $prices = apply_filters('silc_ai_prices', self::PRICES);
        $factory = $this->plugin->core()->llm($providers, (array) apply_filters('silc_ai_models', $models), is_array($prices) ? $prices : self::PRICES);
        foreach ($this->testClients() as $id => $client) {
            $factory->fake($id, $client);
        }

        return $this->factory = $factory;
    }

    /** @return array<string, LlmClient> clients swapped in by tests or dev tools (`silc_ai_clients`) */
    private function testClients(): array
    {
        $clients = apply_filters('silc_ai_clients', []);

        return is_array($clients) ? array_filter($clients, static fn ($c): bool => $c instanceof LlmClient) : [];
    }

    private function key(string $provider): string
    {
        $name = ['openrouter' => 'ai.openrouter_key', 'anthropic' => 'ai.anthropic_key', 'openai' => 'ai.openai_key', 'google' => 'ai.google_key', 'custom' => 'ai.compatible_key'][$provider] ?? null;

        return $name !== null ? (string) $this->plugin->secrets()->get($name) : '';
    }
}
