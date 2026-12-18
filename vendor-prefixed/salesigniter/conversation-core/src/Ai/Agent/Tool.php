<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

/**
 * One tool the model may call. Platforms plug their own in (WordPress: docs search, purchases lookup; mission
 * control: store tools, consent cards). The result is what the model sees (JSON-encoded when it is an array); tools
 * act for the conversation in the context only and never take a customer or shop id from the model.
 */
interface Tool
{
    public function name(): string;

    public function description(): string;

    /** @return array<string, mixed> JSON schema of the input (strict: every property required, no extras) */
    public function schema(): array;

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|string
     */
    public function run(array $input, ToolContext $context): array|string;

    /** A short line the visitor sees while it runs ("Checking your order…"), or null for the generic one. */
    public function statusLine(): ?string;
}
