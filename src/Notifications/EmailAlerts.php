<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Notifications;

use DateTimeImmutable;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;

/**
 * Email alerts (PLAN §13), run by the minute tick: a live chat whose visitor has waited `notify.email_waiting_minutes`
 * without an answer (`notify.email_waiting`), and a request for a person that ran out of time (`notify.email_escalation`),
 * are emailed to the people a push would reach. Each has its own switch; both wait the same minutes. One email per chat
 * and waiting stretch; chats that went quiet over a day ago and email conversations are left alone.
 *
 * The "asked for a person" email carries the visitor's whole message, line breaks kept; the "has waited N minutes"
 * reminder only its first words. Both go as plain text, so nothing the visitor wrote is read as HTML.
 */
final class EmailAlerts
{
    public const MAX_PER_RUN = 20;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** Returns the number of emails sent. */
    public function run(?DateTimeImmutable $now = null): int
    {
        $now ??= $this->plugin->clock()->now();
        $waiting = $this->plugin->settings()->bool('notify.email_waiting');
        $escalations = $this->plugin->settings()->bool('notify.email_escalation');
        if (! $waiting && ! $escalations) {
            return 0;
        }
        $minutes = max(1, $this->plugin->settings()->int('notify.email_waiting_minutes'));
        $db = $this->plugin->db();
        $c = $db->table('conversations');
        $rows = $db->rows(
            "SELECT id, public_id FROM $c WHERE status = 'open' AND handler IN ('unassigned','human') AND last_channel = 'chat'
               AND last_message_at <= %s AND last_message_at >= %s ORDER BY last_message_at ASC LIMIT %d",
            Db::dt($now->modify("-{$minutes} minutes")),
            Db::dt($now->modify('-1 day')),
            self::MAX_PER_RUN * 3
        );
        $sent = 0;
        foreach ($rows as $row) {
            if ($sent >= self::MAX_PER_RUN) {
                break;
            }
            $last = $db->row(
                'SELECT seq, author FROM ' . $db->table('messages') . " WHERE conversation_id = %d AND audience = 'public' AND author <> 'system' AND deleted_at IS NULL ORDER BY seq DESC LIMIT 1",
                (int) $row['id']
            );
            if ($last === null || $last['author'] !== 'contact') {
                continue; // answered
            }
            $key = 'silc_alerted_' . $row['public_id'];
            if ((int) get_transient($key) >= (int) $last['seq']) {
                continue; // already emailed for this stretch
            }
            // before the transient below, so a chat skipped now is still emailed once its switch is on
            $escalated = get_transient('silc_escalated_' . $row['public_id']) !== false;
            if ($escalated ? ! $escalations : ! $waiting) {
                continue;
            }
            $conversation = $this->plugin->core()->conversations()->findByPublicId((string) $row['public_id']);
            if ($conversation === null) {
                continue;
            }
            set_transient($key, (int) $last['seq'], 2 * DAY_IN_SECONDS);
            $notifier = $this->plugin->notifier();
            $summary = $notifier->summary($conversation, $escalated ? 'escalation' : 'message', $escalated);
            foreach (array_slice($notifier->recipients($conversation, $escalated), 0, 10) as $userId) {
                $user = get_userdata($userId);
                if ($user === false || ! is_email($user->user_email)) {
                    continue;
                }
                if ($this->mail($user->user_email, $summary, $escalated, $minutes)) {
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /** @param array<string, string> $summary */
    private function mail(string $to, array $summary, bool $escalated, int $minutes): bool
    {
        // the website the chat came from, else this site
        $site = ($summary['site'] ?? '') !== '' ? (string) $summary['site'] : wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $who = (string) ($summary['who'] ?? ($escalated ? preg_replace('/ is waiting for a person$/', '', $summary['title']) : $summary['title']));
        $subject = $escalated
            /* translators: 1: visitor, 2: site */
            ? sprintf(__('[%2$s] %1$s asked for a person and nobody has answered', 'sales-igniter-live-chat-ai-chatbot-lite'), $who, $site)
            /* translators: 1: visitor, 2: minutes, 3: site */
            : sprintf(_n('[%3$s] %1$s has waited %2$d minute for an answer', '[%3$s] %1$s has waited %2$d minutes for an answer', $minutes, 'sales-igniter-live-chat-ai-chatbot-lite'), $who, $minutes, $site);
        $body = implode("\n\n", [
            /* translators: %s: visitor */
            sprintf(__('%s wrote:', 'sales-igniter-live-chat-ai-chatbot-lite'), $who),
            '"' . $summary['body'] . '"',
            /* translators: %s: link */
            sprintf(__('Answer in the live chat: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), $summary['url']),
            __('You get this because you take chats on this site. Change the alerts under Live chat → Settings → Notifications.', 'sales-igniter-live-chat-ai-chatbot-lite'),
        ]);

        return (bool) wp_mail($to, $subject, $body, ['Content-Type: text/plain; charset=UTF-8']);
    }
}
