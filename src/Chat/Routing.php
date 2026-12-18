<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;

/**
 * Who answers a new chat: a person, the AI or the message form, by the default rule and office hours. Outside office
 * hours operators count only when they switched themselves on (Operators), and "Outside hours" decides between the AI
 * and the message form. The AI counts as available only once the AI module says so (`silc_ai_available`).
 * Filters: `silc_route_decide` may decide first, `silc_route_context` adds to what is known about the chat.
 */
final class Routing
{
    public function __construct(private readonly Plugin $plugin, private readonly Operators $operators)
    {
    }

    public function aiAvailable(): bool
    {
        return (bool) apply_filters('silc_ai_available', false) && $this->plugin->settings()->bool('ai.enabled');
    }

    public function personAvailable(?string $group = null): bool
    {
        return $this->operators->anyAvailable($group);
    }

    /**
     * Who takes a new chat.
     *
     * @return array{handler: Handler, assignee: ?int, rule: ?int, group: ?string, instructions: ?string, reason: string}
     */
    public function forNewChat(?ChatContext $ctx = null): array
    {
        $ctx ??= new ChatContext(hoursOpen: $this->plugin->hours()->isOpen($this->plugin->clock()->now()));
        $decided = apply_filters('silc_route_decide', null, $ctx);
        $decision = is_array($decided) ? $decided : $this->byDefault($ctx);

        return (array) apply_filters('silc_route_new_chat', $decision, $ctx) + $decision;
    }

    /**
     * The context of a chat that starts now.
     *
     * @param array<string, mixed> $page {url?, language?}
     */
    public function contextFor(array $page, string $text, ?int $contactId): ChatContext
    {
        $url = isset($page['url']) && is_string($page['url']) ? mb_substr($page['url'], 0, 2000) : null;
        $language = isset($page['language']) && is_string($page['language']) ? substr(preg_replace('/[^a-z-]/i', '', $page['language']) ?? '', 0, 12) : null;
        if (($language === null || $language === '') && isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $acceptLanguage = sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_ACCEPT_LANGUAGE']));
            $language = substr((string) preg_replace('/[^a-z-].*$/i', '', $acceptLanguage), 0, 12);
        }
        $ctx = new ChatContext(
            url: $url,
            loggedIn: is_user_logged_in(),
            language: $language !== '' ? $language : null,
            text: $text,
            hoursOpen: $this->plugin->hours()->isOpen($this->plugin->clock()->now()),
        );
        $added = apply_filters('silc_route_context', $ctx, $contactId);

        return $added instanceof ChatContext ? $added : $ctx;
    }

    /** Saves what took a new chat (for the inbox, notifications and the AI's instructions). */
    public function remember(int $conversationId, array $decision): void
    {
        if ($decision['rule'] === null && $decision['group'] === null) {
            return;
        }
        $this->plugin->db()->update('conversations', [
            'routing_rule_id' => $decision['rule'],
            'routing_group' => $decision['group'],
        ], ['id' => $conversationId]);
    }

    /** The routing group of a conversation, or null. */
    public function groupOf(int $conversationId): ?string
    {
        $group = $this->plugin->db()->var('SELECT routing_group FROM ' . $this->plugin->db()->table('conversations') . ' WHERE id = %d', $conversationId);

        return $group !== null && $group !== '' ? $group : null;
    }

    /** Extra instructions for the AI on this conversation, or ''. */
    public function instructionsFor(int $conversationId): string
    {
        return (string) apply_filters('silc_route_instructions', '', $conversationId);
    }

    /** Who picks up a resolved conversation the visitor writes in again. */
    public function reopenAs(): Handler
    {
        $rule = $this->plugin->settings()->string('routing.default');

        return $this->aiAvailable() && in_array($rule, ['ai_first', 'person_then_ai'], true) && ! $this->personAvailable()
            ? Handler::Ai
            : Handler::Unassigned;
    }

    // ---- decisions ---------------------------------------------------------------------------------------------------

    /** @return array{handler: Handler, assignee: ?int, rule: ?int, group: ?string, instructions: ?string, reason: string} */
    private function byDefault(ChatContext $ctx): array
    {
        $base = ['rule' => null, 'group' => null, 'instructions' => null];
        $rule = $this->plugin->settings()->string('routing.default');
        $ai = $this->aiAvailable();
        $strategy = $this->plugin->settings()->string('routing.assign_strategy');
        $person = $rule !== 'email_only' && $this->personAvailable();
        if (! $ctx->hoursOpen && ! $person) {
            // outside office hours, with nobody switched on by hand
            $closed = $this->plugin->settings()->string('hours.closed');

            return ['handler' => $closed === 'ai' && $ai && $rule !== 'person_then_email' && $rule !== 'email_only' ? Handler::Ai : Handler::Unassigned, 'assignee' => null, 'reason' => 'hours'] + $base;
        }
        if ($rule === 'ai_first' && $ai) {
            return ['handler' => Handler::Ai, 'assignee' => null, 'reason' => 'default'] + $base;
        }
        if ($person) {
            return $this->toPerson($strategy, null) + $base + ['reason' => 'default'];
        }
        if (in_array($rule, ['person_then_ai', 'ai_first'], true) && $ai) {
            return ['handler' => Handler::Ai, 'assignee' => null, 'reason' => 'default'] + $base;
        }

        return ['handler' => Handler::Unassigned, 'assignee' => null, 'reason' => 'default'] + $base;
    }

    /** @return array{handler: Handler, assignee: ?int} */
    public function toPerson(string $strategy, ?string $group): array
    {
        $assignee = $this->operators->pick($strategy, $group);

        return $assignee !== null
            ? ['handler' => Handler::Human, 'assignee' => $assignee]
            : ['handler' => Handler::Unassigned, 'assignee' => null];
    }
}
