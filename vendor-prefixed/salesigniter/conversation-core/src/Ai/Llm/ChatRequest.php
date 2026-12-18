<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm;

use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Crawl\UrlRules;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Trust;

/**
 * One model turn, provider-neutral. Drivers render it for their API; the order is always tools → system →
 * knowledge → conversation context → conversation, so prompt caches hit on the shared prefix.
 *
 * messages: list of
 *   ['role' => 'user', 'text' => string]
 *   ['role' => 'assistant', 'text' => string, 'tool_calls' => [['id','name','input']], 'raw' => ?array, 'raw_model' => ?string]
 *   ['role' => 'tool', 'tool_call_id' => string, 'name' => string, 'content' => string]
 *   ['role' => 'event', 'text' => string]   (from our software: "a person joined", presence changes)
 *
 * knowledge: list of ['doc_id' => int, 'section' => int, 'title' => string, 'heading' => string, 'url' => string, 'text' => string]
 *            (0.4: plus 'trust' and 'read' from a scoped search: the sections are then given in trust order with a
 *            source label, and the source rules join the system prompt; safety layer 4)
 * tools:     list of ['name' => string, 'description' => string, 'schema' => array]
 */
final class ChatRequest
{
    /**
     * @param list<array<string, mixed>> $knowledge
     * @param list<array<string, mixed>> $messages
     * @param list<array{name: string, description: string, schema: array<string, mixed>}> $tools
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public readonly string $system,
        public readonly array $knowledge,
        public readonly string $context,
        public readonly array $messages,
        public readonly array $tools = [],
        public readonly ?string $effort = 'low',
        public readonly int $maxTokens = 8000,
        public readonly ?string $conversationKey = null,
        public readonly array $meta = [],
    ) {
    }

    /** @param list<array<string, mixed>> $messages */
    public function withMessages(array $messages): self
    {
        return new self($this->system, $this->knowledge, $this->context, $messages, $this->tools, $this->effort, $this->maxTokens, $this->conversationKey, $this->meta);
    }

    /** @param list<array{name: string, description: string, schema: array<string, mixed>}> $tools */
    public function withTools(array $tools): self
    {
        return new self($this->system, $this->knowledge, $this->context, $this->messages, $tools, $this->effort, $this->maxTokens, $this->conversationKey, $this->meta);
    }

    /** @param array<string, mixed> $meta */
    public function withMeta(array $meta): self
    {
        return new self($this->system, $this->knowledge, $this->context, $this->messages, $this->tools, $this->effort, $this->maxTokens, $this->conversationKey, $meta + $this->meta);
    }

    /** The knowledge as tagged sections, for models without native citations. */
    public function knowledgeAsText(): string
    {
        if ($this->knowledge === []) {
            return '';
        }
        $out = [];
        foreach ($this->orderedKnowledge() as $k) {
            $label = self::sourceLabel($k);
            $out[] = sprintf(
                '<doc id="%d" s="%d"%s title="%s" section="%s" url="%s">%s%s</doc>',
                self::int($k['doc_id'] ?? 0),
                self::int($k['section'] ?? 0),
                $label !== '' ? ' source="' . self::attr($label) . '"' : '',
                self::attr($k['title'] ?? ''),
                self::attr($k['heading'] ?? ''),
                self::attr($k['url'] ?? ''),
                "\n",
                trim(self::str($k['text'] ?? '')) . "\n"
            );
        }

        return "<knowledge>\n" . implode("\n", $out) . "\n</knowledge>";
    }

    /** Whether the knowledge carries trust (a scoped search): then the source rules go with it. */
    public function hasSourceLabels(): bool
    {
        foreach ($this->knowledge as $k) {
            if (is_string($k['trust'] ?? null) && $k['trust'] !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * The knowledge in trust order (Answers, your website, websites, other sites), the retriever's order kept within
     * each; unchanged without trust.
     *
     * @return list<array<string, mixed>>
     */
    public function orderedKnowledge(): array
    {
        if (! $this->hasSourceLabels()) {
            return $this->knowledge;
        }
        $rows = $this->knowledge;
        $keys = array_keys($rows);
        usort($keys, static function (int $a, int $b) use ($rows): int {
            $ta = Trust::order(is_string($rows[$a]['trust'] ?? null) ? $rows[$a]['trust'] : Trust::OWN);
            $tb = Trust::order(is_string($rows[$b]['trust'] ?? null) ? $rows[$b]['trust'] : Trust::OWN);

            return [$ta, $a] <=> [$tb, $b];
        });

        return array_map(static fn (int $i): array => $rows[$i], $keys);
    }

    /**
     * A section's source label ("Your answer", "Website: docs.example.com, read 2026-10-01", "Other site: …"), or ''
     * without trust.
     *
     * @param array<string, mixed> $k
     */
    public static function sourceLabel(array $k): string
    {
        $trust = $k['trust'] ?? null;
        if (! is_string($trust) || $trust === '') {
            return '';
        }
        if ($trust === Trust::OWN && self::str($k['doc_type'] ?? '') === Trust::FILE_DOC_TYPE) {
            return Trust::FILE_LABEL;
        }
        $url = self::str($k['url'] ?? '');

        return Trust::label($trust, $url !== '' ? UrlRules::hostKey($url) : '', is_string($k['read'] ?? null) ? $k['read'] : null);
    }

    public static function str(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }

    private static function int(mixed $v): int
    {
        return is_numeric($v) ? (int) $v : 0;
    }

    private static function attr(mixed $v): string
    {
        return str_replace(['"', "\n"], ["'", ' '], self::str($v));
    }
}
