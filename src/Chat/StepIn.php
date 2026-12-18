<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use DateTimeImmutable;
use DateTimeZone;
use SalesIgniter\LiveChat\Ai\Agent;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Status;
use Silc\Vendor\SalesIgniter\ConversationCore\Realtime\Events;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\TransitionResult;
use Throwable;

/**
 * The AI steps in when a person is online but doesn't reply in time (Routing → Who answers, "Let the AI step in when
 * nobody replies within", 2026-10-12). The state lives in the core (`armAiStepIn`, `aiStepIn`); this class is
 * the WordPress side:
 *
 * - who may: the step-in is on, the AI is usable (on, a key, budget left), the chat's routing rule (or the default
 *   rule, A person then the AI / The AI first) lets the AI answer, it is not outside office hours with "ask for an
 *   email", and someone is online;
 * - when it is armed: after the visitor's chat message (a new chat, or after an operator's reply with the second
 *   switch) and after the visitor asked for a person;
 * - when it fires: on the visitor's polls and requests (behind the autoloaded `silc_ai_step_in_next`, so an idle
 *   poll costs one option read) and on the minute tick, so a minute means about a minute. The core's row lock makes
 *   it fire once even when a poll and the tick race; the answer itself runs under the AI's own lock;
 * - an operator typing a reply (a typing event in the last few seconds) gets the same time once more;
 * - a visitor who asked for a person and has nothing waiting gets a short line from the AI itself; otherwise the AI
 *   answers the waiting message(s): the widget streams it, and the tick answers when the tab is gone.
 */
final class StepIn
{
    public const NEXT_OPTION = 'silc_ai_step_in_next';

    /** An operator typing event this recent counts as "typing a reply now". */
    public const TYPING_SECONDS = 8;

    private const LOCK = 'silc:stepin';

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** The step-in time in seconds (0 = off), as the core uses it. */
    public function seconds(): int
    {
        return $this->plugin->core()->config->aiStepInSeconds;
    }

    /**
     * What the AI says when it steps in for a visitor who asked for a person and has nothing waiting. Filter
     * `silc_ai_waiting_text` (the text, and the conversation when there is one, so a module can word it for this chat).
     */
    public static function waitingText(?Conversation $conversation = null): string
    {
        return (string) apply_filters('silc_ai_waiting_text', __('No one from the team is free at the moment. I can keep helping you in the meantime, and a person will still reply here.', 'sales-igniter-live-chat-ai-chatbot-lite'), $conversation);
    }

    /**
     * Why the AI may not step in for this conversation, or null when it may.
     * 'off' | 'ai' (off, no key, budget) | 'rule' (its routing rule or the default rule) | 'hours'
     */
    public function blocker(Conversation $c): ?string
    {
        if ($this->seconds() === 0) {
            return 'off';
        }
        if (! $this->ruleAllows((int) $c->id)) {
            return 'rule';
        }
        if (! $this->plugin->hours()->isOpen($this->plugin->clock()->now()) && $this->plugin->settings()->string('hours.closed') === 'email') {
            return 'hours';
        }
        if (! $this->plugin->ai()->available()) {
            return 'ai';
        }

        return null;
    }

    private function ruleAllows(int $conversationId): bool
    {
        $allowed = apply_filters('silc_ai_step_in_allowed', null, $conversationId);
        if (is_bool($allowed)) {
            return $allowed;
        }

        return in_array($this->plugin->settings()->string('routing.default'), ['person_then_ai', 'ai_first'], true);
    }

    // ---- arming ------------------------------------------------------------------------------------------------------

    /** After the visitor's chat message: start the clock when a person is awaited. */
    public function afterContactMessage(Conversation $c): void
    {
        $this->guarded(function () use ($c): void {
            if ($this->mayArm($c)) {
                $this->arm($c, $this->operatorReplied((int) $c->id));
            }
        });
    }

    /** After the visitor asked for a person ("Talk to a person", or the AI's hand-over) and someone is online. */
    public function afterAskForPerson(Conversation $c): void
    {
        $this->guarded(function () use ($c): void {
            if ($c->liveWaitUntil !== null && $this->mayArm($c)) {
                $this->arm($c, false);
            }
        });
    }

    private function mayArm(Conversation $c): bool
    {
        return $c->status === Status::Open
            && $c->handler !== Handler::Ai
            && ! $c->aiSteppedIn
            && $c->aiStepInAt === null
            && $this->seconds() > 0
            && $this->plugin->routing()->personAvailable()
            && $this->blocker($c) === null;
    }

    private function arm(Conversation $c, bool $operatorReplied): void
    {
        $changed = $this->plugin->core()->conversations()->armAiStepIn($c, $operatorReplied);
        if ($changed->changed() && $changed->conversation->aiStepInAt !== null) {
            $this->remember($changed->conversation->aiStepInAt->getTimestamp());
        }
    }

    /** Keeps the earliest deadline in an autoloaded option, so polls check it without a query. */
    private function remember(int $at): void
    {
        $next = (int) get_option(self::NEXT_OPTION, 0);
        if ($next === 0 || $at < $next) {
            update_option(self::NEXT_OPTION, $at, true);
        }
    }

    // ---- firing ------------------------------------------------------------------------------------------------------

    /** For every poll and visitor request: steps in where a deadline passed (an option read when none did). */
    public function checkDue(): int
    {
        $next = (int) get_option(self::NEXT_OPTION, 0);
        if ($next === 0 || $next > $this->plugin->clock()->now()->getTimestamp()) {
            return 0;
        }

        return $this->guarded(fn (): int => $this->runDue(5)) ?? 0;
    }

    /** The minute tick, and a due poll: every conversation whose deadline passed. Returns how many the AI stepped in on. */
    public function runDue(int $max = 20): int
    {
        $lock = $this->plugin->lock();
        if (! $lock->acquire(self::LOCK, 60)) {
            return 0; // another request is on it
        }
        try {
            $done = 0;
            foreach ($this->plugin->core()->conversations()->dueAiStepIns($this->plugin->clock()->now(), $max) as $c) {
                if ($this->process($c)) {
                    $done++;
                }
            }
            $this->recompute();

            return $done;
        } finally {
            $lock->release(self::LOCK);
        }
    }

    private function process(Conversation $c): bool
    {
        $service = $this->plugin->core()->conversations();
        if ($this->blocker($c) !== null) {
            // the AI can't help (switched off, budget, a rule): the live wait and email carry on as before
            $service->cancelAiStepIn($c);

            return false;
        }
        $name = $c->handler === Handler::Human && $c->assigneeId !== null ? $this->plugin->operators()->name($c->assigneeId) : '';
        $changed = $service->aiStepIn($c, $this->operatorTyping($c), $name);
        if (! $changed->result->has(TransitionResult::SIGNAL_AI_STEPPED_IN)) {
            return false; // not due after all, taken over meanwhile, or waiting once for a typing operator
        }
        $after = $changed->conversation;
        if (self::askedForPerson($after) && ! $this->plugin->ai()->needsAnswer($after)) {
            // the visitor asked for a person and nothing waits: the AI says so itself (no model call)
            $this->plugin->core()->conversations()->postFromAi($after, self::waitingText($after), ['step_in' => 'asked'], Agent::NAME);
        }
        do_action('silc_ai_stepped_in', $after);

        return true;
    }

    /** The earliest deadline still armed, for the next poll's check. */
    private function recompute(): void
    {
        $db = $this->plugin->db();
        $min = $db->var('SELECT MIN(ai_step_in_at) FROM ' . $db->table('conversations') . " WHERE status = 'open' AND ai_step_in_at IS NOT NULL");
        $at = $min !== null ? (new DateTimeImmutable($min, new DateTimeZone('UTC')))->getTimestamp() : 0;
        if ((int) get_option(self::NEXT_OPTION, 0) !== $at) {
            update_option(self::NEXT_OPTION, $at, true);
        }
    }

    // ---- facts -------------------------------------------------------------------------------------------------------

    /** The visitor asked for a person and waits live (the AI's hand-over or "Talk to a person"). */
    public static function askedForPerson(Conversation $c): bool
    {
        return $c->status === Status::Open && $c->handler === Handler::Unassigned && $c->liveWaitUntil !== null;
    }

    /** An operator replied in public since the chat was last closed (a reopened chat starts a new stretch). */
    public function operatorReplied(int $conversationId): bool
    {
        $db = $this->plugin->db();
        $m = $db->table('messages');

        return (int) $db->var(
            "SELECT COUNT(*) FROM $m WHERE conversation_id = %d AND author = 'operator' AND audience = 'public'
               AND seq > COALESCE((SELECT MAX(x.seq) FROM $m x WHERE x.conversation_id = %d AND x.author = 'system' AND x.meta LIKE %s), 0)",
            $conversationId,
            $conversationId,
            '%"key":"closed"%'
        ) > 0;
    }

    /** An operator is typing a reply (not a note) right now: a typing event on the chat in the last few seconds. */
    public function operatorTyping(Conversation $c): bool
    {
        $db = $this->plugin->db();

        // the outbox stamps events with the wall clock, so this compares with it too
        return $db->var(
            'SELECT id FROM ' . $db->table('events') . " WHERE channel = %s AND type = 'typing' AND payload LIKE %s AND created_at >= %s ORDER BY id DESC LIMIT 1",
            Events::conversationChannel($c->publicId),
            '%"who":"operator"%',
            gmdate('Y-m-d H:i:s', time() - self::TYPING_SECONDS)
        ) !== null;
    }

    /**
     * A failure here must never break the visitor's message or poll.
     *
     * @template T
     * @param callable(): T $fn
     * @return T|null
     */
    private function guarded(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            error_log('silc: AI step-in failed: ' . $e->getMessage()); // phpcs:ignore

            return null;
        }
    }
}
