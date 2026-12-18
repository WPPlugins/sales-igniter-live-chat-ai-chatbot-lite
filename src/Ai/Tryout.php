<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\AgentLoop;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\AnswerReview;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\CitationMarkers;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\Handoff;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\PromptParts;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\ToolContext;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\ToolRegistry;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\ChatRequest;

/**
 * One question through the whole agent without a conversation (Settings → AI agent → "Try it", `wp silc ai try`,
 * `wp silc eval`): the same retrieval, prompt, models, fallback, markers and price review as a real chat, and
 * nothing is saved except the usage line ("test"). Optional visitor facts let the eval play a logged-in customer.
 */
final class Tryout
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * @param list<string>|null $visitorFacts
     * @return array<string, mixed>
     */
    public function run(string $question, ?string $pageUrl = null, ?array $visitorFacts = null, string $purpose = 'test', ?int $siteId = null): array
    {
        $site = $siteId !== null ? $this->plugin->websiteById($siteId) : null;
        if ($site !== null && ! $site->isHome()) {
            // "Visitor on" another website: its instructions, its set, its sections first
            return $this->plugin->ai()->onSite($site, fn (): array => $this->runOn($question, $pageUrl, $visitorFacts, $purpose));
        }

        return $this->runOn($question, $pageUrl, $visitorFacts, $purpose);
    }

    /**
     * @param list<string>|null $visitorFacts
     * @return array<string, mixed>
     */
    private function runOn(string $question, ?string $pageUrl, ?array $visitorFacts, string $purpose): array
    {
        $agent = $this->plugin->ai();
        $site = $agent->site();
        $models = $agent->models();
        $id = $models->answerId();
        if ($id === '' || ! $models->ready($id)) {
            return ['error' => __('Add a key for the answer model first.', 'sales-igniter-live-chat-ai-chatbot-lite')];
        }
        $docs = $agent->selection()->docIds($site);
        // the product the question or the page names, as in a chat (1.0.7)
        $several = $agent->focus()->several($docs);
        $focus = $several ? $agent->focus()->decide([$question], $pageUrl, null, [], $docs, $site->isHome()) : null;
        $search = $agent->retriever()->search($question, $pageUrl, docs: $docs, siteId: $site->id, focus: $focus);
        $online = $this->plugin->routing()->personAvailable();
        $parts = new PromptParts(
            system: $agent->prompt()->system(),
            knowledge: $several ? $agent->focus()->label($search['rows']) : $search['rows'],
            context: $agent->prompt()->context($pageUrl, null, null, $visitorFacts, $online, null, more: $focus !== null ? ['product' => $agent->focus()->line($focus, $docs)] : []),
            maxTokens: 1200,
        );
        $request = new ChatRequest($parts->system, $parts->knowledge, $parts->context, [['role' => 'user', 'text' => $question]], [], $parts->effort, $parts->maxTokens, 'try-' . wp_generate_password(8, false));
        $fallbackId = $models->fallbackId();
        $loop = new AgentLoop(5, (array) apply_filters('silc_ai_retry_delays', [2, 5]));
        $result = $loop->run(
            $models->client($id),
            $request,
            new ToolRegistry(...$agent->tools()),
            new ToolContext(0, 'try', null, ['page_url' => $pageUrl], true),
            null,
            $fallbackId !== '' && $models->ready($fallbackId) ? $models->client($fallbackId) : null,
        );
        [$text, $handoff] = Handoff::extract($result->text);
        $parsed = (new CitationMarkers($parts->knowledge))->parse($text);
        $blocked = $parsed['text'] !== '' ? (AnswerReview::uncitedAmounts())($parsed['text'], $result, $parts) : null;
        $agent->usage()->log($purpose, $result->model, $result->usage, null, null, $result->ttftMs, $result->durationMs, $result->error !== null && $text === '' ? 'failed' : ($blocked !== null ? 'blocked' : ($handoff !== null ? 'handoff' : 'answered')));

        return [
            'answer' => $parsed['text'],
            'raw' => $result->text,
            'sources' => Present::sources($parsed['citations']),
            'cited' => self::cited($parsed['citations'], $parts->knowledge),
            'citations' => ['valid' => $parsed['valid'], 'invalid' => $parsed['invalid']],
            'handoff' => $handoff ?? $blocked,
            'blocked' => $blocked,
            'shown' => $blocked !== null ? \Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\AiOptions::BLOCKED_TEXT : $parsed['text'],
            'tools' => array_map(static fn (array $c): array => ['name' => (string) $c['name'], 'input' => $c['input'], 'result' => $c['result']], $result->toolCalls),
            'retrieved' => array_map(static fn (array $r): array => ['doc' => $r['doc_id'], 'section' => $r['section'], 'title' => $r['title'], 'heading' => $r['heading'], 'url' => $r['url'], 'product' => $r['product'], 'type' => $r['post_type'], 'site' => $r['site_id']] + ($purpose === 'eval' ? ['text' => $r['text']] : []), $search['rows']),
            'site' => $site->id,
            'product' => $search['product'],
            'search' => ['keyword' => $search['keyword'], 'semantic' => $search['semantic']],
            'model' => $result->model,
            'fellBack' => $result->fellBack,
            'costUsd' => round((float) $result->usage['cost_usd'], 6),
            'tokens' => ['in' => $result->usage['input'], 'out' => $result->usage['output']],
            'ttftMs' => $result->ttftMs,
            'durationMs' => $result->durationMs,
            'error' => $result->error,
        ];
    }

    /**
     * The text of the sections an answer cited (for the eval's judge and "Try it").
     *
     * @param list<array<string, mixed>> $citations
     * @param list<array<string, mixed>> $knowledge
     * @return list<array{title: string, heading: string, text: string}>
     */
    private static function cited(array $citations, array $knowledge): array
    {
        $out = [];
        foreach ($citations as $c) {
            foreach ($knowledge as $k) {
                if ((int) $k['doc_id'] === (int) ($c['doc_id'] ?? 0) && (int) $k['section'] === (int) ($c['section'] ?? 0)) {
                    $out[] = ['title' => (string) $k['title'], 'heading' => (string) $k['heading'], 'text' => (string) $k['text']];
                }
            }
        }

        return $out;
    }
}
