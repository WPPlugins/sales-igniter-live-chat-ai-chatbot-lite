<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use Closure;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Capabilities;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatEvent;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatRequest;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmClient;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Prompts;
use Throwable;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WP_Error;

/**
 * The WordPress AI Client (WordPress 7.0 and newer, Settings > Connectors) as a model: the site owner's connected
 * provider answers. It has no streaming, so an answer arrives whole, and no tools. Costs aren't reported, so the
 * monthly budget doesn't count these calls. Embeddings stay with the plugin's own keys.
 */
final class WordPressClient implements LlmClient
{
    public const ID = 'wordpress:auto';

    /** @param (Closure(string): object)|null $prompt makes the prompt builder (tests) */
    public function __construct(private readonly ?Closure $prompt = null)
    {
    }

    /** Whether this WordPress has the AI Client and the site allows it. */
    public static function available(): bool
    {
        return function_exists('wp_ai_client_prompt') && function_exists('wp_supports_ai') && wp_supports_ai();
    }

    /**
     * Whether a provider is connected there (Settings > Connectors) that can write text. Asking can list models, so
     * the answer is kept for five minutes.
     */
    public static function configured(): bool
    {
        if (! self::available()) {
            return false;
        }

        // the filter lets a host say yes or no itself (tests, a site that wires its provider some other way)
        return (bool) apply_filters('silc_wordpress_ai_configured', self::connected());
    }

    private static function connected(): bool
    {
        $kept = get_transient('silc_wpai_text');
        if ($kept !== false) {
            return $kept === '1';
        }
        try {
            $ready = (bool) wp_ai_client_prompt('ping')->is_supported_for_text_generation();
        } catch (Throwable) {
            $ready = false;
        }
        set_transient('silc_wpai_text', $ready ? '1' : '0', 5 * MINUTE_IN_SECONDS);

        return $ready;
    }

    public function id(): string
    {
        return self::ID;
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(promptCaching: 'none', contextWindow: 128000, tools: false);
    }

    public function stream(ChatRequest $request): iterable
    {
        try {
            [$system, $turns] = self::render($request);
            $last = array_pop($turns);
            if ($last === null || $last['role'] !== 'user') {
                yield ChatEvent::error('There is no question to answer.');

                return;
            }
            $builder = ($this->prompt ?? static fn (string $text): object => wp_ai_client_prompt($text))($last['text']);
            $builder = $builder->using_system_instruction($system)->using_max_tokens($request->maxTokens);
            if ($turns !== []) {
                $builder = $builder->with_history(...self::history($turns));
            }
            $result = $builder->generate_text_result();
        } catch (Throwable $e) {
            yield ChatEvent::error($e->getMessage(), true);

            return;
        }
        if ($result instanceof WP_Error) {
            yield ChatEvent::error($result->get_error_message(), true);

            return;
        }
        yield ChatEvent::text((string) $result->toText());
        $usage = $result->getTokenUsage();
        yield ChatEvent::usage($usage->getPromptTokens(), $usage->getCompletionTokens(), 0, 0, null, 'wordpress');
        yield ChatEvent::done('end_turn');
    }

    /**
     * The request as a system instruction and plain turns: tool steps are left out, the conversation's context goes
     * in front of the first turn, and a conversation always starts with the visitor.
     *
     * @return array{0: string, 1: list<array{role: string, text: string}>}
     */
    public static function render(ChatRequest $request): array
    {
        $parts = [trim($request->system)];
        if ($request->knowledge !== []) {
            $parts[] = Prompts::CITATION_RULES;
        }
        if ($request->hasSourceLabels()) {
            $parts[] = Prompts::SOURCE_RULES;
        }
        $parts[] = Prompts::APP_EVENT_RULES;
        if ($request->knowledge !== []) {
            $parts[] = $request->knowledgeAsText();
        }
        $turns = [];
        foreach ($request->messages as $message) {
            $text = ChatRequest::str($message['text'] ?? '');
            $turn = match ($message['role'] ?? '') {
                'user' => ['role' => 'user', 'text' => Prompts::neutralise($text)],
                'event' => ['role' => 'user', 'text' => Prompts::appEvent($text)],
                'assistant' => ['role' => 'model', 'text' => $text],
                default => null,
            };
            if ($turn === null || $turn['text'] === '' || ($turns === [] && $turn['role'] !== 'user')) {
                continue;
            }
            if ($turns === [] && $request->context !== '') {
                $turn['text'] = $request->context . "\n\n" . $turn['text'];
            }
            $turns[] = $turn;
        }

        return [implode("\n\n", $parts), $turns];
    }

    /**
     * @param list<array{role: string, text: string}> $turns
     * @return list<UserMessage|ModelMessage>
     */
    private static function history(array $turns): array
    {
        return array_map(static fn (array $turn): object => $turn['role'] === 'user'
            ? new UserMessage([new MessagePart($turn['text'])])
            : new ModelMessage([new MessagePart($turn['text'])]), $turns);
    }
}
