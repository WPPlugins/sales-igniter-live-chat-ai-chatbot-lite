<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Notifications;

use DateTimeImmutable;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Support\SecretFinder;
use SalesIgniter\LiveChat\Chat\ReplyLater;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;

/**
 * A message left while nobody could answer, run by the minute tick: the team gets it by email with the visitor's
 * address as Reply-To, so pressing Reply in a mail app answers the visitor. One email per stretch of messages, once the
 * visitor has given their address or stopped writing. The waiting alert then leaves that stretch alone.
 *
 * A chat whose visitor asked for a person nobody could answer live (ReplyLater) counts too: also when someone shows
 * online but the live wait ran out, and also when the AI wrote last (its hand-over is no answer). When the email went
 * before the visitor left an address and they leave one later, it goes once more with the Reply-To, so the team can
 * still answer them by email.
 */
final class MessageLeftAlerts
{
    public const MAX_PER_RUN = 20;

    /** How long a visitor with no address on file gets to give one, in minutes, before the alert goes without it. */
    private const WAIT_FOR_ADDRESS = 2;

    /**
     * The most of a stretch one email carries, in characters: 20 messages at the chat's 5,000-character limit. Only a
     * flood of messages reaches it; the email then says the rest is in the chat. (It was 4,000 before, which cut
     * a single long message short.)
     */
    public const MAX_TEXT = 100000;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** Returns the number of emails sent. */
    public function run(?DateTimeImmutable $now = null): int
    {
        if (! $this->plugin->settings()->bool('notify.email_message_left')) {
            return 0;
        }
        // someone online answers in the chat; only a chat whose live wait ran out still needs the email
        $someoneOnline = $this->plugin->routing()->personAvailable();
        $now ??= $this->plugin->clock()->now();
        $db = $this->plugin->db();
        $c = $db->table('conversations');
        $rows = $db->rows(
            "SELECT id, public_id, last_message_at FROM $c WHERE status = 'open' AND handler IN ('unassigned','human') AND last_channel = 'chat'
               AND last_message_at >= %s ORDER BY last_message_at ASC LIMIT %d",
            Db::dt($now->modify('-1 day')),
            self::MAX_PER_RUN * 3
        );
        $replyLater = new ReplyLater($db);
        $sent = 0;
        foreach ($rows as $row) {
            if ($sent >= self::MAX_PER_RUN) {
                break;
            }
            $last = $db->row(
                'SELECT seq, author FROM ' . $db->table('messages') . " WHERE conversation_id = %d AND audience = 'public' AND author <> 'system' AND deleted_at IS NULL ORDER BY seq DESC LIMIT 1",
                (int) $row['id']
            );
            if ($last === null || ! in_array($last['author'], ['contact', 'ai'], true)) {
                continue; // answered by a person, or nothing written
            }
            $conversation = null;
            if ($someoneOnline || $last['author'] === 'ai') {
                $conversation = $this->plugin->core()->conversations()->findByPublicId((string) $row['public_id']);
                if ($conversation === null || ! $replyLater->is($conversation)) {
                    continue; // someone online answers in the chat, or the AI answered
                }
            }
            // the stretch: the visitor's messages, up to their latest
            $upto = $last['author'] === 'contact' ? (int) $last['seq'] : (int) $db->var(
                'SELECT MAX(seq) FROM ' . $db->table('messages') . " WHERE conversation_id = %d AND audience = 'public' AND author = 'contact' AND deleted_at IS NULL",
                (int) $row['id']
            );
            if ($upto <= 0) {
                continue;
            }
            $key = 'silc_alerted_' . $row['public_id'];
            $noAddress = 'silc_alerted_noaddr_' . $row['public_id'];
            $from = (int) get_transient($key);
            $conversation ??= $this->plugin->core()->conversations()->findByPublicId((string) $row['public_id']);
            if ($conversation === null) {
                continue;
            }
            $address = $this->address($conversation);
            if ($from >= $upto) {
                // already emailed for this stretch; once more if it went without an address and one came since
                $earlier = get_transient($noAddress);
                if ($address === null || ! is_array($earlier)) {
                    continue;
                }
                delete_transient($noAddress);
                $sent += $this->send($conversation, (int) $row['id'], (int) ($earlier['from'] ?? 0), $address);
                continue;
            }
            if ($address === null && (string) $row['last_message_at'] > Db::dt($now->modify('-' . self::WAIT_FOR_ADDRESS . ' minutes'))) {
                continue; // they may still be typing their address
            }
            set_transient($key, $upto, 2 * DAY_IN_SECONDS);
            if ($address === null) {
                set_transient($noAddress, ['from' => $from], 2 * DAY_IN_SECONDS);
            } else {
                delete_transient($noAddress);
            }
            $sent += $this->send($conversation, (int) $row['id'], $from, $address);
        }

        return $sent;
    }

    /** Emails the visitor's messages after `$from` to the people who take this chat. Returns the number sent. */
    private function send(Conversation $conversation, int $conversationId, int $from, ?string $address): int
    {
        $notifier = $this->plugin->notifier();
        $summary = $notifier->summary($conversation);
        $text = $this->text($conversationId, $from);
        $sent = 0;
        foreach (array_slice($notifier->recipients($conversation, true), 0, 10) as $userId) {
            $user = get_userdata($userId);
            if ($user !== false && is_email($user->user_email) && $this->mail($user->user_email, $summary, $text, $address)) {
                $sent++;
            }
        }

        return $sent;
    }

    private function address(Conversation $conversation): ?string
    {
        $contact = $conversation->contactId !== null ? $this->plugin->core()->contacts()->find($conversation->contactId) : null;
        $email = sanitize_email((string) $contact?->primaryEmail);

        return is_email($email) ? $email : null;
    }

    /** What the visitor wrote since the last alert, in full. A password or key pasted into the chat stays out of the email. */
    private function text(int $conversationId, int $afterSeq): string
    {
        $db = $this->plugin->db();
        $bodies = $db->rows(
            'SELECT body_text FROM ' . $db->table('messages') . " WHERE conversation_id = %d AND seq > %d AND author = 'contact' AND audience = 'public' AND deleted_at IS NULL ORDER BY seq ASC",
            $conversationId,
            $afterSeq
        );
        $lines = [];
        foreach ($bodies as $body) {
            $line = Notifier::fullText((new SecretFinder())->mask((string) $body['body_text']));
            if ($line !== '') {
                $lines[] = $line;
            }
        }
        $text = implode("\n\n", $lines);
        if (mb_strlen($text) > self::MAX_TEXT) {
            $text = rtrim(mb_substr($text, 0, self::MAX_TEXT)) . "…\n\n" . __('(The rest is in the chat.)', 'sales-igniter-live-chat-ai-chatbot-lite');
        }

        return $text !== '' ? $text : __('Sent a file', 'sales-igniter-live-chat-ai-chatbot-lite');
    }

    /** @param array<string, string> $summary */
    private function mail(string $to, array $summary, string $text, ?string $address): bool
    {
        $site = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $who = trim((string) preg_replace('/\s+/u', ' ', $summary['who']));
        /* translators: 1: visitor, 2: site */
        $subject = sprintf(__('[%2$s] %1$s left a message', 'sales-igniter-live-chat-ai-chatbot-lite'), $who, $site);
        $body = implode("\n\n", [
            /* translators: %s: visitor */
            sprintf(__('%s wrote:', 'sales-igniter-live-chat-ai-chatbot-lite'), $who),
            $text,
            $address !== null
                /* translators: %s: the visitor's email address */
                ? sprintf(__('Press Reply to write to them at %s.', 'sales-igniter-live-chat-ai-chatbot-lite'), $address)
                : __("They didn't leave an email address.", 'sales-igniter-live-chat-ai-chatbot-lite'),
            /* translators: %s: link */
            sprintf(__('See the chat: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), $summary['url']),
            __('You get this because you take chats on this site. Change the alerts under Live chat → Settings → Notifications.', 'sales-igniter-live-chat-ai-chatbot-lite'),
        ]);

        // plain text: the visitor's words arrive as written, line breaks kept, nothing read as HTML
        $headers = ['Content-Type: text/plain; charset=UTF-8'];
        if ($address !== null) {
            $headers[] = 'Reply-To: ' . $address;
        }

        return (bool) wp_mail($to, $subject, $body, $headers);
    }
}
