<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Notifications;

use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Realtime\Events;
use Silc\Vendor\SalesIgniter\ConversationCore\Support\SecretFinder;

/**
 * Who hears about what (PLAN §13).
 *
 * - A visitor's message: the operators channel gets `contact.message` {conversation, seq, assignee}, and the app plays
 *   the sound and shows the browser notification. The `silc_notify` action names the people it concerns: the assignee,
 *   or, for an unassigned chat, the operators taking chats (everyone who can answer when nobody is).
 * - An escalation (a request for a person that ran out of time): the same people.
 */
final class Notifier
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** @param array<array-key, mixed> $payload */
    public function onEvent(string $channel, string $event, array $payload): void
    {
        if ($event === 'message.created' && str_starts_with($channel, 'conversation.')
            && ($payload['author'] ?? null) === 'contact' && ($payload['audience'] ?? null) === 'public') {
            $conversation = $this->plugin->core()->conversations()->findByPublicId(substr($channel, strlen('conversation.')));
            if ($conversation === null) {
                return;
            }
            $this->plugin->outbox()->publish(Events::OPERATORS, 'contact.message', [
                'conversation' => $conversation->publicId,
                'seq' => (int) ($payload['seq'] ?? 0),
                'assignee' => $conversation->assigneeId,
            ]);
            do_action('silc_notify', $conversation, 'message', $this->recipients($conversation), null);

            return;
        }
        if ($event === 'escalation.created' && $channel === Events::OPERATORS && is_string($payload['conversation'] ?? null)) {
            $conversation = $this->plugin->core()->conversations()->findByPublicId((string) $payload['conversation']);
            if ($conversation !== null) {
                do_action('silc_notify', $conversation, 'escalation', $this->recipients($conversation, true), null);
                set_transient('silc_escalated_' . $conversation->publicId, time(), DAY_IN_SECONDS);
            }
        }
    }

    /**
     * Who should hear about a conversation: its assignee, else the operators taking chats, else everyone who can
     * answer. An escalation goes to the team even when someone is assigned.
     *
     * @return list<int>
     */
    public function recipients(Conversation $conversation, bool $team = false): array
    {
        if ($conversation->assigneeId !== null && ! $team) {
            return [$conversation->assigneeId];
        }
        $taking = [];
        $everyone = [];
        $inGroup = [];
        // a routing rule's group hears first (when any of them is taking chats)
        $group = $this->plugin->routing()->groupOf((int) $conversation->id);
        foreach ($this->plugin->operators()->presences() as $p) {
            $everyone[] = $p->operatorId;
            if ($p->toggleOn) {
                $taking[] = $p->operatorId;
                if ($group !== null && in_array($group, $p->groups, true)) {
                    $inGroup[] = $p->operatorId;
                }
            }
        }
        $list = $inGroup !== [] ? $inGroup : ($taking !== [] ? $taking : $everyone);
        if ($team && $conversation->assigneeId !== null && ! in_array($conversation->assigneeId, $list, true)) {
            $list[] = $conversation->assigneeId;
        }

        /** @var list<int> $list */
        $list = array_values(array_unique(array_map('intval', (array) apply_filters('silc_notify_recipients', $list, $conversation, $team))));

        return $list;
    }

    /**
     * A nudge for one operator about a conversation (a reminder that came due, a snooze that ended): an in-app
     * event for their open tabs and a push to their devices.
     */
    public function nudge(Conversation $conversation, int $userId, string $title, string $body): void
    {
        $this->plugin->outbox()->publish(Events::OPERATORS, 'operator.nudge', [
            'conversation' => $conversation->publicId,
            'user' => $userId,
            'title' => mb_substr($title, 0, 120),
            'body' => mb_substr($body, 0, 140),
        ]);
        do_action('silc_notify', $conversation, 'reminder', [$userId], ['title' => $title, 'body' => $body]);
    }

    /**
     * What a notification says: the person, their last message, and where a tap goes.
     *
     * `$full` (a notification about the message itself: the browser notification, a push, the "asked for a person"
     * and reply emails): the whole message, its line breaks kept. Otherwise (the "has waited N minutes"
     * reminder) its first words on one line, at most 140 characters.
     *
     * @return array{title: string, who: string, site: string, body: string, url: string, tag: string, conversation: string, kind: string}
     */
    public function summary(Conversation $conversation, string $kind = 'message', bool $full = false): array
    {
        $db = $this->plugin->db();
        $contact = $conversation->contactId !== null
            ? $db->row('SELECT public_id, name FROM ' . $db->table('contacts') . ' WHERE id = %d', $conversation->contactId)
            : null;
        $name = $contact !== null && trim((string) $contact['name']) !== ''
            ? trim((string) $contact['name'])
            : Present::visitorLabel((string) ($contact['public_id'] ?? $conversation->publicId));
        $text = (string) $db->var(
            'SELECT body_text FROM ' . $db->table('messages') . " WHERE conversation_id = %d AND author = 'contact' AND audience = 'public' AND deleted_at IS NULL ORDER BY seq DESC LIMIT 1",
            (int) $conversation->id
        );
        // a password or key pasted into the chat never goes out in a notification
        $text = (new SecretFinder())->mask($text);
        $text = $full ? self::fullText($text) : self::firstWords($text);
        $title = $kind === 'escalation'
            /* translators: %s: visitor name */
            ? sprintf(__('%s is waiting for a person', 'sales-igniter-live-chat-ai-chatbot-lite'), $name)
            : $name;
        // a chat that came from another website names it
        $site = $conversation->id !== null ? $this->plugin->websiteOf((int) $conversation->id) : null;
        $siteName = $site !== null && ! $site->isHome() ? $site->name : null;
        if ($siteName !== null) {
            /* translators: 1: the notification's title, 2: website name */
            $title = sprintf(__('%1$s · %2$s', 'sales-igniter-live-chat-ai-chatbot-lite'), $title, $siteName);
        }

        return [
            'title' => $title,
            'who' => $name,
            'site' => $siteName ?? '',
            'body' => $text !== '' ? $text : __('Sent a file', 'sales-igniter-live-chat-ai-chatbot-lite'),
            'url' => admin_url('admin.php?page=silc#/inbox/all/' . $conversation->publicId),
            'tag' => 'silc-' . $conversation->publicId,
            'conversation' => $conversation->publicId,
            'kind' => $kind,
        ];
    }

    /** A message as written: line breaks kept (at most one blank line in a row), spaces at line ends dropped. */
    public static function fullText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/[ \t]+$/mu', '', $text);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /** The first words of a message on one line, at most 140 characters. */
    public static function firstWords(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > 140 ? rtrim(mb_substr($text, 0, 139)) . '…' : $text;
    }
}
