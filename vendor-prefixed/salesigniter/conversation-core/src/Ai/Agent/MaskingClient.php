<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Capabilities;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatRequest;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmClient;

/**
 * Wraps a client so the visitor's text and the context reach it with personal data masked. Likely secrets
 * (`Vault\SecretScanner`) are masked in every message and the context; `$secretsOnly` (a model that may see personal
 * data) masks only those.
 */
final class MaskingClient implements LlmClient
{
    public function __construct(private readonly LlmClient $inner, private readonly PiiMask $mask, private readonly bool $secretsOnly = false)
    {
    }

    public function stream(ChatRequest $request): iterable
    {
        $messages = array_map(function (array $m): array {
            if (! is_string($m['text'] ?? null)) {
                return $m;
            }
            $text = ($m['role'] ?? '') === 'user' && ! $this->secretsOnly ? $this->mask->mask($m['text']) : $this->mask->maskSecrets($m['text']);

            $m['text'] = $text;

            return $m;
        }, $request->messages);
        $masked = new ChatRequest(
            $request->system,
            $request->knowledge,
            $this->secretsOnly ? $this->mask->maskSecrets($request->context) : $this->mask->mask($request->context),
            $messages,
            $request->tools,
            $request->effort,
            $request->maxTokens,
            $request->conversationKey,
            $request->meta,
        );

        return $this->inner->stream($masked);
    }

    public function capabilities(): Capabilities
    {
        return $this->inner->capabilities();
    }

    public function id(): string
    {
        return $this->inner->id();
    }
}
