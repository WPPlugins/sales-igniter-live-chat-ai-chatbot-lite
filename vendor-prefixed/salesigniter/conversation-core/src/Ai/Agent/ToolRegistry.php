<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

use Throwable;

/** The tools of one turn: their definitions for the model, and running a call by name. */
final class ToolRegistry
{
    /** @var array<string, Tool> */
    private array $tools = [];

    public function __construct(Tool ...$tools)
    {
        foreach ($tools as $tool) {
            $this->add($tool);
        }
    }

    public function add(Tool $tool): self
    {
        $this->tools[$tool->name()] = $tool;

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /** @return list<array{name: string, description: string, schema: array<string, mixed>}> */
    public function definitions(): array
    {
        return array_values(array_map(static fn (Tool $t): array => ['name' => $t->name(), 'description' => $t->description(), 'schema' => $t->schema()], $this->tools));
    }

    /**
     * Runs one call and returns what the model sees. Unknown tools and failures become an error result the model can
     * explain, never an exception (the message is generic: tool errors may hold private details).
     *
     * @param array<string, mixed> $input
     */
    public function run(string $name, array $input, ToolContext $context): string
    {
        $tool = $this->tools[$name] ?? null;
        if ($tool === null) {
            return '{"error":"unknown_tool"}';
        }
        try {
            $result = $tool->run($input, $context);
        } catch (Throwable) {
            return '{"error":"tool_failed","message":"The tool could not run. Say that the check did not work and offer a person."}';
        }

        return is_string($result) ? $result : (string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function statusLine(string $name): string
    {
        return ($this->tools[$name] ?? null)?->statusLine() ?? 'Working on it…';
    }
}
