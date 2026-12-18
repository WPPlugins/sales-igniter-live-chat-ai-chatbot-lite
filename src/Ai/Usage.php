<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;

/**
 * The AI ledger (`silc_ai_usage`, PLAN §8.3 item 9) and the monthly budget (item 7): every model call (answers,
 * summaries, suggestions, embeddings, tests) logs its model, tokens, cost, timing and outcome. When the month's spend
 * reaches the budget the AI stops taking chats (they go to a person or email) and the admins get one email that
 * month. A budget of 0 switches the AI off. Months are calendar months in UTC.
 */
final class Usage
{
    public const ALERT_OPTION = 'silc_ai_budget_alert';

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * @param array<string, mixed> $usage input, output, cache_read, cost_usd, cost_source
     */
    public function log(string $purpose, string $model, array $usage, ?int $conversationId = null, ?int $messageId = null, ?int $ttftMs = null, ?int $durationMs = null, ?string $outcome = null): void
    {
        $this->plugin->db()->insert('ai_usage', [
            'conversation_id' => $conversationId,
            'message_id' => $messageId,
            'purpose' => mb_substr($purpose, 0, 16),
            'model' => mb_substr($model, 0, 191),
            'in_tokens' => max(0, (int) ($usage['input'] ?? 0)),
            'out_tokens' => max(0, (int) ($usage['output'] ?? 0)),
            'cache_tokens' => max(0, (int) ($usage['cache_read'] ?? 0)),
            'cost_usd' => round(max(0.0, (float) ($usage['cost_usd'] ?? 0)), 6),
            'cost_source' => isset($usage['cost_source']) && $usage['cost_source'] !== '' ? mb_substr((string) $usage['cost_source'], 0, 40) : null,
            'ttft_ms' => $ttftMs,
            'duration_ms' => $durationMs,
            'outcome' => $outcome !== null ? mb_substr($outcome, 0, 20) : null,
            'created_at' => Db::dt($this->plugin->clock()->now()),
        ]);
        if ((float) ($usage['cost_usd'] ?? 0) > 0) {
            wp_cache_delete('silc_ai_month', 'silc');
        }
    }

    public function monthStart(): string
    {
        return $this->plugin->clock()->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-01 00:00:00');
    }

    public function monthToDate(): float
    {
        $cached = wp_cache_get('silc_ai_month', 'silc');
        if (is_array($cached) && ($cached['month'] ?? '') === $this->monthStart()) {
            return (float) $cached['usd'];
        }
        $db = $this->plugin->db();
        $usd = (float) $db->var('SELECT COALESCE(SUM(cost_usd), 0) FROM ' . $db->table('ai_usage') . ' WHERE created_at >= %s', $this->monthStart());
        wp_cache_set('silc_ai_month', ['month' => $this->monthStart(), 'usd' => $usd], 'silc', 60);

        return $usd;
    }

    public function budget(): float
    {
        return max(0.0, (float) $this->plugin->settings()->get('ai.budget_month_usd'));
    }

    public function budgetReached(): bool
    {
        return $this->monthToDate() >= $this->budget();
    }

    /**
     * Emails the admins once a month when the budget is reached, unless "Email admins when the AI budget is reached"
     * (`notify.admin_alerts`) is off.
     */
    public function alertIfReached(): bool
    {
        if (! $this->plugin->settings()->bool('notify.admin_alerts') || $this->budget() <= 0 || ! $this->budgetReached()) {
            return false;
        }
        $month = substr($this->monthStart(), 0, 7);
        if (get_option(self::ALERT_OPTION) === $month) {
            return false;
        }
        update_option(self::ALERT_OPTION, $month, false);
        $emails = [];
        foreach (get_users(['capability' => Capabilities::MANAGE_SETTINGS, 'fields' => ['user_email']]) as $user) {
            $emails[] = (string) $user->user_email;
        }
        $emails = array_values(array_unique(array_filter($emails)));
        if ($emails === []) {
            return false;
        }
        /* translators: %s: text filled in by the plugin. */
        $subject = sprintf(__('[%s] The live chat AI reached its monthly budget', 'sales-igniter-live-chat-ai-chatbot-lite'), wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES));
        $body = sprintf(
            /* translators: 1: spent, 2: budget, 3: settings link */
            (string) apply_filters('silc_budget_mail_text', __("The AI Chatbot has used US$%1\$s of its US$%2\$s budget this month, so new chats now go to your team or the message form until the 1st.\n\nTo let it go on, raise the budget in Live chat → Settings → AI Chatbot:\n%3\$s", 'sales-igniter-live-chat-ai-chatbot-lite')),
            number_format($this->monthToDate(), 2),
            number_format($this->budget(), 2),
            admin_url('admin.php?page=silc#/settings/ai')
        );
        wp_mail($emails, $subject, $body);

        return true;
    }

    /** @return array<string, mixed> the month so far, for the AI settings screen */
    public function summary(): array
    {
        $db = $this->plugin->db();
        $t = $db->table('ai_usage');
        $since = $this->monthStart();
        $by = [];
        foreach ($db->rows("SELECT purpose, COUNT(*) AS calls, SUM(cost_usd) AS usd, SUM(in_tokens) AS tin, SUM(out_tokens) AS tout FROM $t WHERE created_at >= %s GROUP BY purpose", $since) as $r) {
            $by[(string) $r['purpose']] = ['calls' => (int) $r['calls'], 'usd' => round((float) $r['usd'], 4), 'in' => (int) $r['tin'], 'out' => (int) $r['tout']];
        }
        $answers = $db->row("SELECT COUNT(*) AS n, AVG(ttft_ms) AS ttft, COUNT(DISTINCT conversation_id) AS chats, SUM(cost_usd) AS usd FROM $t WHERE purpose = 'answer' AND created_at >= %s AND (outcome IS NULL OR outcome NOT IN ('failed', 'dropped'))", $since) ?? [];
        $chats = (int) ($answers['chats'] ?? 0);

        return [
            'month' => substr($since, 0, 7),
            'spent' => round($this->monthToDate(), 4),
            'budget' => $this->budget(),
            'reached' => $this->budgetReached(),
            'byPurpose' => $by,
            'answers' => (int) ($answers['n'] ?? 0),
            'chats' => $chats,
            'perChat' => $chats > 0 ? round((float) $answers['usd'] / $chats, 5) : null,
            'ttftMs' => isset($answers['ttft']) ? (int) round((float) $answers['ttft']) : null,
        ];
    }
}
