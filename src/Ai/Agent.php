<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use SalesIgniter\LiveChat\Ai\Knowledge\Chunker;
use SalesIgniter\LiveChat\Ai\Knowledge\Docs;
use SalesIgniter\LiveChat\Ai\Knowledge\Embeddings;
use SalesIgniter\LiveChat\Ai\Knowledge\Indexer;
use SalesIgniter\LiveChat\Ai\Knowledge\LinkGuard;
use SalesIgniter\LiveChat\Ai\Knowledge\Products;
use SalesIgniter\LiveChat\Ai\Knowledge\OwnPosts;
use SalesIgniter\LiveChat\Ai\Knowledge\ProductFocus;
use SalesIgniter\LiveChat\Ai\Knowledge\Retriever;
use SalesIgniter\LiveChat\Ai\Knowledge\Selection;
use SalesIgniter\LiveChat\Ai\Knowledge\Sources;
use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Data\DbRead;
use SalesIgniter\LiveChat\Plugin;
use SalesIgniter\LiveChat\Website;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\AiOptions;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\AnswerReview;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\PiiMask;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\PromptParts;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\ToolRegistry;
use Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\Ranking;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\TurnResult;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Author;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Status;
use Throwable;

/**
 * The AI agent on WordPress (PLAN §8): decides whether the AI may answer, builds the prompt (docs found for the
 * visitor's words, live price facts, what we know about a proven visitor), runs the core's `AiResponder`, and then
 * does the platform's part: the usage ledger and budget, the hand-over to a person (`askForPerson` and a summary
 * for the team), an offer of a person after N answers, and a short apology plus hand-over when the model failed.
 *
 * One answer at a time per conversation (lock `silc:ai:{id}`); the widget streams it (`POST …/ai`), and the minute
 * tick answers anything the widget didn't ask for (a closed tab, an old browser).
 */
final class Agent
{
    public const NAME = 'AI assistant';

    public const FAILED_TEXT = "Sorry, I can't answer right now. I've asked the team to help you.";

    public const LOCK_SECONDS = 150;

    /** @var array<string, object> */
    private array $parts = [];

    /** @var array<string, callable(Plugin, self): object> parts added by `provide()`, kept over a plugin reset */
    private static array $provided = [];

    /** The website the conversation being answered belongs to: its name, instructions, knowledge, tools. */
    private ?Website $site = null;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    // ---- parts ---------------------------------------------------------------------------------------------------

    public function models(): Models
    {
        return $this->part(Models::class, fn (): Models => new Models($this->plugin));
    }

    public function usage(): Usage
    {
        return $this->part(Usage::class, fn (): Usage => new Usage($this->plugin));
    }

    public function prompt(): Prompt
    {
        return $this->part(Prompt::class, fn (): Prompt => new Prompt($this->plugin));
    }

    public function sources(): Sources
    {
        return $this->part(Sources::class, static fn (): Sources => new Sources());
    }

    public function products(): Products
    {
        return $this->part(Products::class, static fn (): Products => new Products());
    }

    /** Which of the site's products a chat is about (1.0.7). */
    public function focus(): ProductFocus
    {
        return $this->part(ProductFocus::class, fn (): ProductFocus => new ProductFocus($this->plugin, $this->products()));
    }

    public function embeddings(): Embeddings
    {
        return $this->part(Embeddings::class, fn (): Embeddings => new Embeddings($this->plugin));
    }

    public function retriever(): Retriever
    {
        return $this->part(Retriever::class, fn (): Retriever => new Retriever($this->plugin, $this->products(), $this->embeddings()));
    }

    public function indexer(): Indexer
    {
        return $this->part(Indexer::class, fn (): Indexer => new Indexer($this->plugin, $this->sources(), $this->products(), $this->embeddings(), new Chunker(), $this->selection(), $this->docs()));
    }

    /** What the AI reads. */
    public function selection(): Selection
    {
        return $this->part(Selection::class, function (): Selection {
            $selection = apply_filters('silc_kb_selection', null, $this->plugin);

            return $selection instanceof Selection ? $selection : new OwnPosts($this->plugin, $this->sources());
        });
    }

    public function docs(): Docs
    {
        return $this->part(Docs::class, fn (): Docs => new Docs($this->plugin));
    }

    /** The hosts a link in an AI answer may point to (1.1.0, safety layer 5). */
    public function linkGuard(): LinkGuard
    {
        return $this->part(LinkGuard::class, fn (): LinkGuard => new LinkGuard($this->plugin));
    }

    /**
     * Adds a named part, called as `$agent->name()` and built on first use.
     *
     * @param callable(Plugin, self): object $factory
     */
    public static function provide(string $name, callable $factory): void
    {
        self::$provided[$name] = $factory;
    }

    /** @param array<int, mixed> $args */
    public function __call(string $name, array $args): object
    {
        if (! isset(self::$provided[$name])) {
            throw new \BadMethodCallException(esc_html(self::class . '::' . $name . '()'));
        }

        return $this->part('provided:' . $name, fn (): object => (self::$provided[$name])($this->plugin, $this));
    }

    /**
     * @template T of object
     * @param class-string<T>|string $id
     * @param callable(): T $make
     * @return T
     */
    private function part(string $id, callable $make): object
    {
        /** @var T */
        return $this->parts[$id] ??= $make();
    }

    // ---- availability --------------------------------------------------------------------------------------------

    /**
     * Why the AI can't take chats right now, or null when it can.
     * 'off' | 'no_key' | 'budget'
     */
    public function blocker(): ?string
    {
        if (! $this->plugin->settings()->bool('ai.enabled')) {
            return 'off';
        }
        $id = $this->models()->answerId();
        if ($id === '' || ! $this->models()->ready($id)) {
            return 'no_key';
        }
        if ($this->usage()->budgetReached()) {
            return 'budget';
        }

        return null;
    }

    public function available(): bool
    {
        return $this->blocker() === null;
    }

    // ---- answering -----------------------------------------------------------------------------------------------

    /**
     * The AI owes this conversation an answer: it is the AI's (or the AI stepped in for a person who didn't reply in
     * time), open, and the visitor wrote last.
     */
    public function needsAnswer(Conversation $c): bool
    {
        if (! $c->state()->aiMayAnswer()) {
            return false;
        }
        $last = $this->lastPublic($c);

        return $last !== null && $last->author === Author::Contact;
    }

    private function lastPublic(Conversation $c): ?Message
    {
        $lastSeq = (int) ($this->plugin->conversationData()->extra((int) $c->id)['last_seq'] ?? 0);
        $recent = $this->plugin->core()->conversations()->messages($c, max(0, $lastSeq - 30), 50, true);
        for ($i = count($recent) - 1; $i >= 0; $i--) {
            if ($recent[$i]->author !== Author::System) {
                return $recent[$i];
            }
        }

        return null;
    }

    /** The website of the answer in progress (site 1 outside one). */
    public function site(): Website
    {
        return $this->site ?? $this->plugin->website();
    }

    /**
     * Runs `$fn` as if answering on a website ("Try it" with "Visitor on", the eval): its instructions and set.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function onSite(Website $site, callable $fn): mixed
    {
        $before = $this->site;
        $this->site = $site;
        try {
            return $fn();
        } finally {
            $this->site = $before;
        }
    }

    /**
     * The tools the AI may call this turn: whatever `silc_ai_tools` adds, and only real tools.
     *
     * @return list<\Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\Tool>
     */
    public function tools(): array
    {
        return array_values(array_filter((array) apply_filters('silc_ai_tools', [], $this->plugin), static fn ($t): bool => $t instanceof \Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\Tool));
    }

    /**
     * Answers the visitor's latest message, if the AI owes one.
     *
     * @param (callable(string, array<string, mixed>): void)|null $emit delta | status | error | done (done carries the
     *        saved message as the visitor sees it and the conversation)
     */
    public function answer(Conversation $conversation, ?callable $emit = null, ?string $pageUrl = null, ?string $pageTitle = null): ?TurnResult
    {
        $before = $this->site;
        $this->site = $this->plugin->websiteOf((int) $conversation->id);
        try {
            return $this->answerOnSite($conversation, $emit, $pageUrl, $pageTitle);
        } finally {
            $this->site = $before;
        }
    }

    private function answerOnSite(Conversation $conversation, ?callable $emit, ?string $pageUrl, ?string $pageTitle): ?TurnResult
    {
        $emit ??= static function (string $event, array $data): void {
        };
        $id = (int) $conversation->id;
        $lock = $this->plugin->lock();
        if (! $lock->acquire('silc:ai:' . $id, self::LOCK_SECONDS)) {
            $emit('busy', []);

            return null;
        }
        try {
            $core = $this->plugin->core();
            $fresh = $this->fresh($id) ?? $conversation;
            if (! $this->needsAnswer($fresh)) {
                $emit('idle', []);

                return null;
            }
            // a module may take this conversation from the AI, or say what kind of answer it is and what closes it
            $turn = (array) apply_filters('silc_ai_turn', ['stop' => false, 'kind' => 'answer', 'footer' => ''], $fresh);
            if (! empty($turn['stop'])) {
                $emit('done', $this->doneData($this->fresh($id) ?? $fresh, null));

                return null;
            }
            $blocker = $this->blocker();
            if ($blocker !== null && $fresh->handler !== Handler::Ai) {
                // it stepped in for a person, who has the chat already: the AI just stops helping
                $this->plugin->core()->conversations()->cancelAiStepIn($fresh);
                $emit('done', $this->doneData($fresh, null));

                return null;
            }
            if ($blocker !== null) {
                // the AI can't go on (budget reached, key removed): a person or email takes it from here
                $this->handOver($fresh, $blocker === 'budget' ? 'the AI budget for this month is used up' : 'the AI is not available');
                $emit('done', $this->doneData($fresh, null));

                return null;
            }
            $prompt = $this->promptFor($fresh, $pageUrl, $pageTitle);
            $models = $this->models();
            $fallbackId = $models->fallbackId();
            $fallback = $fallbackId !== '' && $models->ready($fallbackId) ? $models->client($fallbackId) : null;
            $options = new AiOptions(
                fallback: $fallback,
                agentName: self::NAME,
                maskPii: $this->plugin->settings()->bool('ai.mask_pii'),
                retryDelays: (array) apply_filters('silc_ai_retry_delays', [2, 5]),
                toolAttributes: $this->toolAttributes($fresh, $pageUrl),
                review: AnswerReview::uncitedAmounts(),
                rewrite: $this->linkRewrite((string) ($turn['footer'] ?? '')),
            );
            $tools = new ToolRegistry(...$this->tools());
            $result = $core->ai()->respond($fresh, $models->client($models->answerId()), $prompt, $tools, $this->guardedEmit($emit), $options);
            $outcome = match (true) {
                $result->skipped === TurnResult::SKIPPED_DROPPED => 'dropped',
                $result->skipped !== null => 'skipped',
                $result->message === null => 'failed',
                $result->blocked !== null => 'blocked',
                $result->handoff !== null => 'handoff',
                default => 'answered',
            };
            $this->usage()->log((string) ($turn['kind'] ?? 'answer'), $result->model, $result->usage, $id, $result->message?->id, $result->ttftMs, $result->durationMs, $outcome);
            do_action('silc_ai_turn_done', $result, $id);
            $this->usage()->alertIfReached();

            $after = $this->fresh($id) ?? $fresh;
            if ($outcome === 'failed') {
                $after = $this->failed($after, (string) $result->error);
            } elseif ($result->handoff !== null) {
                $after = $this->handOver($after, $result->handoff);
            }
            if ($result->message !== null || $outcome === 'failed') {
                $emit('done', $this->doneData($after, $result->message));
            }

            return $result;
        } catch (Throwable $e) {
            error_log('silc: AI answer failed: ' . $e->getMessage()); // phpcs:ignore
            $emit('error', ['message' => __('The assistant could not answer. Please try again or ask for a person.', 'sales-igniter-live-chat-ai-chatbot-lite')]);

            return null;
        } finally {
            $lock->release('silc:ai:' . $id);
        }
    }

    /**
     * The link guard on the answer itself (1.2.0, core 0.4.1 `AiOptions::$rewrite`): a link the guard doesn't allow
     * becomes text before the answer is saved, so the inbox, the widget and the away digest by email get the same
     * text. The widget and the inbox still apply the guard when they show older answers. `$footer` closes the answer.
     *
     * @return \Closure(string, TurnResult, PromptParts): string
     */
    private function linkRewrite(string $footer = ''): \Closure
    {
        $site = $this->site();
        $guard = $this->linkGuard();

        return static function (string $text, TurnResult $result, PromptParts $prompt) use ($site, $guard, $footer): string {
            $guarded = $guard->guard($text, $site, $prompt->knowledge)['text'];

            return $footer !== '' ? rtrim($guarded) . "\n\n" . $footer : $guarded;
        };
    }

    /**
     * What the tools may know about this chat (`ToolContext::$attributes`): the visitor's address for the rental
     * tools' per-address limit (a web request only; never stored) and the page they are on.
     *
     * @return array<string, mixed>
     */
    private function toolAttributes(Conversation $c, ?string $pageUrl): array
    {
        $origin = $this->plugin->conversationData()->extra((int) $c->id)['origin_url'] ?? null;
        $web = ! (defined('WP_CLI') && WP_CLI) && ! wp_doing_cron() && isset($_SERVER['REMOTE_ADDR']); // phpcs:ignore

        return [
            'ip' => $web ? \SalesIgniter\LiveChat\Chat\RateLimiter::clientIp() : null,
            'page_url' => $pageUrl !== null && $pageUrl !== '' ? $pageUrl : (is_string($origin) ? $origin : null),
        ];
    }

    /**
     * The prompt for this conversation's next answer. `$operatorReplying`: a draft for a team member (Suggest a
     * reply), who is answering now, so the team counts as online.
     */
    public function promptFor(Conversation $c, ?string $pageUrl = null, ?string $pageTitle = null, bool $operatorReplying = false): PromptParts
    {
        $before = $this->site;
        $this->site = $this->plugin->websiteOf((int) $c->id);
        try {
            return $this->promptOnSite($c, $pageUrl, $pageTitle, $operatorReplying);
        } finally {
            $this->site = $before;
        }
    }

    private function promptOnSite(Conversation $c, ?string $pageUrl, ?string $pageTitle, bool $operatorReplying): PromptParts
    {
        $data = $this->plugin->conversationData();
        $origin = $data->extra((int) $c->id)['origin_url'] ?? null;
        $pageUrl = $pageUrl !== null && $pageUrl !== '' ? $pageUrl : (is_string($origin) ? $origin : null);
        $contact = $c->contactId !== null ? $this->plugin->core()->contacts()->find($c->contactId) : null;
        // the website's own set (or this site's, "Same as"); the page is matched on any website, its own sections first
        $site = $this->site();
        $docs = $this->selection()->docIds($site);
        // which product the chat is about, when the docs cover several (RBS-1053): their words, purchases, the page
        $several = $this->focus()->several($docs);
        $focus = $several ? $this->focusFor($c, $pageUrl, is_string($origin) ? $origin : null, $contact, $docs, $site->isHome()) : null;
        $query = $this->query($c);
        $followUp = $this->followUp($c);
        if ($followUp !== null) {
            // both questions are embedded in one call (the two searches below used to make two, one after the other)
            $this->embeddings()->warm([Ranking::clean($query), Ranking::clean($followUp)], (int) $c->id);
        }
        $search = $this->retriever()->search(
            $query,
            $pageUrl,
            conversationId: (int) $c->id,
            docs: $docs,
            siteId: $site->id,
            focus: $focus,
        );
        if ($followUp !== null) {
            // searched with the question before, a short follow-up can drown in it: also on its own, when that matches
            $alone = $this->retriever()->search($followUp, $pageUrl, conversationId: (int) $c->id, docs: $docs, siteId: $site->id, confidence: true, focus: $focus);
            $search['rows'] = Retriever::merge($search['rows'], $alone['rows']);
        }
        if ($several) {
            $search['rows'] = $this->focus()->label($search['rows']);
        }
        $more = [];
        if ($focus !== null) {
            $more['product'] = $this->focus()->line($focus, $docs);
        }
        $files = $this->filesLine($c);
        if ($files !== '') {
            $more['files'] = $files;
        }
        $now = $this->plugin->clock()->now();
        $online = $operatorReplying || $this->plugin->routing()->personAvailable();

        return new PromptParts(
            system: $this->prompt()->system($this->plugin->routing()->instructionsFor((int) $c->id)),
            knowledge: $search['rows'],
            context: $this->prompt()->context(
                $pageUrl,
                $pageTitle,
                $contact?->name,
                $contact !== null ? apply_filters('silc_ai_visitor_facts', null, $contact) : null,
                $online,
                $online ? null : Present::time($this->plugin->hours()->nextOpen($now)),
                $operatorReplying ? null : $this->stepInMode($c),
                $contact !== null ? (string) apply_filters('silc_ai_contact_block', '', $contact, (int) $c->id) : '',
                $this->lastPublic($c),
                $more,
            ),
            effort: 'low',
            maxTokens: 1200,
        );
    }

    /**
     * How the AI is helping when it stepped in for a person: 'asked_first' (the visitor asked for a person; its
     * first answer since stepping in says nobody is free yet), 'asked', 'busy' (a person is online but hasn't
     * replied), or null (an ordinary AI chat).
     */
    public function stepInMode(Conversation $c): ?string
    {
        if (! $c->aiSteppedIn || $c->handler === Handler::Ai) {
            return null;
        }
        if (! \SalesIgniter\LiveChat\Chat\StepIn::askedForPerson($c)) {
            return 'busy';
        }
        $lastSeq = (int) ($this->plugin->conversationData()->extra((int) $c->id)['last_seq'] ?? 0);
        $recent = $this->plugin->core()->conversations()->messages($c, max(0, $lastSeq - 40), 60);
        for ($i = count($recent) - 1; $i >= 0; $i--) {
            $m = $recent[$i];
            if ($m->author === Author::Ai) {
                return 'asked';
            }
            if ($m->author === Author::System && ($m->meta['key'] ?? null) === 'ai_step_in_waiting') {
                return 'asked_first';
            }
        }

        return 'asked_first';
    }

    /**
     * The chat's product (`ProductFocus::decide`): the visitor's messages, the page, where the chat started and what
     * they bought (filter `silc_ai_visitor_products`: `['products' => list<kb slug>, 'proven' => bool]`, `proven` only
     * for a WordPress login or a verified address).
     *
     * @param list<int>|null $docs
     * @return array{product: string, from: string, owned: list<string>}
     */
    public function focusFor(Conversation $c, ?string $pageUrl, ?string $originUrl, ?object $contact, ?array $docs, bool $ownSite = true): array
    {
        $purchases = $contact !== null ? apply_filters('silc_ai_visitor_products', ['products' => [], 'proven' => false], $contact, (int) $c->id) : [];

        return $this->focus()->decide($this->visitorTexts($c), $pageUrl, $originUrl, is_array($purchases) ? $purchases : [], $docs, $ownSite);
    }

    /**
     * A context line about files the visitor sent (RBS-1053: the AI said a screenshot "didn't come through"). The
     * model reads text only, so it is told a file reached the team, that it can't see it, and what to ask instead.
     * Kinds only, never file names (a name can carry personal details).
     */
    public function filesLine(Conversation $c): string
    {
        $byMessage = $this->plugin->attachments()->byMessage((int) $c->id);
        if ($byMessage === []) {
            return '';
        }
        $lastId = null;
        $mine = [];
        foreach ($this->plugin->core()->conversations()->messages($c, 0, 500, true) as $m) {
            if ($m->author === Author::Contact) {
                $lastId = (int) $m->id;
                $mine[(int) $m->id] = true;
            }
        }
        $last = [];
        $earlier = 0;
        foreach ($byMessage as $messageId => $files) {
            if (! isset($mine[(int) $messageId])) {
                continue; // a file the team sent
            }
            foreach ($files as $f) {
                if ((int) $messageId === $lastId) {
                    $last[] = self::fileKind((string) ($f['mime'] ?? ''));
                } else {
                    $earlier++;
                }
            }
        }
        if ($last === [] && $earlier === 0) {
            return '';
        }
        $what = $last !== []
            ? 'their last message has ' . self::count($last) . ' attached' . ($earlier > 0 ? ' (and ' . $earlier . ' more file' . ($earlier > 1 ? 's' : '') . ' earlier in the chat)' : '')
            : 'they attached ' . $earlier . ' file' . ($earlier > 1 ? 's' : '') . ' earlier in the chat';

        return 'files from the visitor: ' . $what . '. The files arrived and the team can see them, but you cannot open files or see images. '
            . 'Never say a file did not come through or could not be sent. If you need what it shows, say you can\'t view images or files yourself and ask them to describe it or type the words or error they see.';
    }

    private static function fileKind(string $mime): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            $mime === 'application/pdf' => 'PDF',
            default => 'file',
        };
    }

    /** @param list<string> $kinds "an image", "2 images and a PDF" */
    private static function count(array $kinds): string
    {
        $parts = [];
        foreach (array_count_values($kinds) as $kind => $n) {
            $parts[] = $n === 1 ? ($kind === 'image' ? 'an image' : 'a ' . $kind) : $n . ' ' . $kind . 's';
        }

        return implode(' and ', $parts);
    }

    /** Under this many words a visitor message is a short follow-up, searched with the one before. */
    public const FOLLOW_UP_WORDS = 6;

    /** What to search the docs for: the visitor's last message, with the one before when it is a short follow-up. */
    public function query(Conversation $c): string
    {
        $mine = $this->visitorTexts($c);
        $last = $mine !== [] ? $mine[count($mine) - 1] : '';
        if (count($mine) > 1 && str_word_count($last) < self::FOLLOW_UP_WORDS) {
            $last = $mine[count($mine) - 2] . ' ' . $last;
        }

        return (new PiiMask())->mask(mb_substr($last, 0, 1000));
    }

    /**
     * A short follow-up question on its own (masked), or null when the last message isn't one. Searched together
     * with the question before, "How much does it cost?" after a question about email replies found eight
     * email-reply sections and no prices (1.3.0 release check), so a short question is searched alone as well and
     * its sections share the prompt. Not for "thanks" or "yes please": only a question (a "?" or a question word
     * first), and only what matches well (`confidence`).
     */
    public function followUp(Conversation $c): ?string
    {
        $mine = $this->visitorTexts($c);
        $last = trim($mine !== [] ? $mine[count($mine) - 1] : '');
        if (count($mine) < 2 || str_word_count($last) >= self::FOLLOW_UP_WORDS) {
            return null;
        }
        if (! str_contains($last, '?') && preg_match('/^(how|what|which|when|where|who|why|is|are|do|does|did|can|could|will|would|should|any|have|has)\b/i', $last) !== 1) {
            return null;
        }

        return (new PiiMask())->mask(mb_substr($last, 0, 1000));
    }

    /** @return list<string> the visitor's messages, oldest first */
    private function visitorTexts(Conversation $c): array
    {
        $texts = [];
        foreach ($this->plugin->core()->conversations()->messages($c, 0, 500, true) as $m) {
            if ($m->author === Author::Contact) {
                $texts[] = $m->bodyText;
            }
        }

        return $texts;
    }

    /**
     * Deltas pass through until the answer shows a money amount; from then on the visitor sees the text only once
     * the uncited-price review has passed it (the `done` event), so a guessed price never flashes on screen.
     */
    private function guardedEmit(callable $emit): callable
    {
        $holding = false;

        return static function (string $event, array $data) use ($emit, &$holding): void {
            if ($event === 'delta') {
                if (! $holding && preg_match('/[$€£]|\b(USD|EUR|GBP)\b/u', (string) ($data['text'] ?? '')) === 1) {
                    $holding = true;
                    $emit('status', ['text' => __('Checking the details…', 'sales-igniter-live-chat-ai-chatbot-lite')]);
                }
                if (! $holding) {
                    $emit('delta', $data);
                }

                return;
            }
            if ($event === 'done') {
                return; // the platform sends its own `done` with the saved message
            }
            $emit($event, $data);
        };
    }

    /** @return array<string, mixed> */
    private function doneData(Conversation $c, ?Message $message): array
    {
        $fresh = $this->fresh((int) $c->id) ?? $c;

        return [
            'seq' => $message?->seq,
            'conversation' => $fresh->publicId,
            'handler' => $fresh->handler->value,
            'offerPerson' => $this->offerPerson($fresh),
        ];
    }

    /** The AI asks for a person: the core's hand-over, then a summary for the team (in the background). */
    public function handOver(Conversation $c, string $reason): Conversation
    {
        if ($c->handler !== Handler::Ai) {
            return $c;
        }
        do_action('silc_ai_before_handover', $c, $reason);
        $changed = $this->plugin->core()->conversations()->askForPerson($c, $this->plugin->routing()->personAvailable());
        // someone is online: the AI steps back in if nobody joins in time (Routing → Who answers)
        $this->plugin->stepIn()->afterAskForPerson($changed->conversation);
        do_action('silc_asked_for_person', $changed, 'ai', Handler::Ai->value);
        do_action('silc_ai_handoff', $changed->conversation, $reason);

        return $changed->conversation;
    }

    /** No answer and no text: a short apology from the assistant, then a person. */
    private function failed(Conversation $c, string $error): Conversation
    {
        $this->plugin->core()->conversations()->postFromAi($c, self::FAILED_TEXT, ['error' => $error !== '' ? mb_substr($error, 0, 300) : 'no answer', 'handoff' => 'the AI could not answer'], self::NAME);

        return $this->handOver($this->fresh((int) $c->id) ?? $c, 'the AI could not answer');
    }

    /** After N AI answers in one chat the widget offers a person more visibly (PLAN §8.3 item 3). */
    public function offerPerson(Conversation $c): bool
    {
        if ($c->handler !== Handler::Ai || $c->status === Status::Resolved) {
            return false;
        }
        $db = $this->plugin->db();
        $count = (int) $db->var('SELECT COUNT(*) FROM ' . $db->table('messages') . " WHERE conversation_id = %d AND author = 'ai'", (int) $c->id);

        return $count >= max(1, $this->plugin->settings()->int('ai.handoff_after_replies'));
    }

    private function fresh(int $id): ?Conversation
    {
        try {
            return $this->plugin->core()->conversations()->get($id);
        } catch (Throwable $e) {
            DbRead::caught('Agent::fresh', $e);

            return null;
        }
    }

    /**
     * Answers AI conversations nobody asked about yet (the tick): the visitor wrote more than 20 seconds ago and the
     * widget never opened the answer stream.
     */
    public function answerPending(int $max = 5): int
    {
        if (! $this->available()) {
            return 0;
        }
        $db = $this->plugin->db();
        $c = $db->table('conversations');
        $m = $db->table('messages');
        $cutoff = gmdate('Y-m-d H:i:s', $this->plugin->clock()->now()->getTimestamp() - 20);
        $ids = $db->col(
            "SELECT c.id FROM $c c JOIN $m m ON m.conversation_id = c.id AND m.seq = c.last_seq
              WHERE c.handler = 'ai' AND c.status = 'open' AND m.author = 'contact' AND m.created_at <= %s
              ORDER BY c.last_message_at ASC LIMIT %d",
            $cutoff,
            $max
        );
        // where the AI stepped in for a person, the step-in line comes after the visitor's message
        $ids = array_values(array_unique(array_merge($ids, $db->col(
            "SELECT c.id FROM $c c WHERE c.ai_stepped_in = 1 AND c.status = 'open'
                AND (SELECT m.author FROM $m m WHERE m.conversation_id = c.id AND m.audience = 'public' AND m.author <> 'system' ORDER BY m.seq DESC LIMIT 1) = 'contact'
                AND (SELECT MAX(x.created_at) FROM $m x WHERE x.conversation_id = c.id AND x.author = 'contact') <= %s
              ORDER BY c.last_message_at ASC LIMIT %d",
            $cutoff,
            $max
        ))));
        $done = 0;
        foreach ($ids as $id) {
            $conversation = $this->fresh((int) $id);
            if ($conversation !== null && $this->answer($conversation) !== null) {
                $done++;
            }
        }

        return $done;
    }
}
