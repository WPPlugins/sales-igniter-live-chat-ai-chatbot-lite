<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm;

/** The one interface the agent loop talks to. Drivers: OpenAI-compatible (OpenRouter, OpenAI, Google, any URL), Anthropic, fake. */
interface LlmClient
{
    /** @return iterable<ChatEvent> */
    public function stream(ChatRequest $request): iterable;

    public function capabilities(): Capabilities;

    /** "provider:model" */
    public function id(): string;
}
