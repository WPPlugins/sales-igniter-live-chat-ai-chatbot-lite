<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Inbox;

use DateTimeImmutable;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Audience;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Status;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\OperatorAvailability;
use Throwable;
use WP_Error;

/**
 * What brings a conversation back to someone later (PLAN §15 P6): snooze (the core's "pending" until a time, or
 * until the visitor writes), reminders for one operator, the visitor's rating of the chat, and moving a chat to
 * the next operator when its assignee went away and the visitor is still waiting (PLAN §13 "escalation runs from
 * push to email to the next operator"). The minute tick runs the timed parts.
 */
final class Followups
{
    public const MAX_SNOOZE_DAYS = 90;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    // ---- snooze -----------------------------------------------------------------------------------------------------

    /**
     * Snoozes until a time (UTC), or until the visitor writes (null). The visitor writing always wakes it.
     */
    public function snooze(Conversation $c, ?DateTimeImmutable $until): Conversation|WP_Error
    {
        $now = $this->plugin->clock()->now();
        if ($until !== null && ($until <= $now || $until > $now->modify('+' . self::MAX_SNOOZE_DAYS . ' days'))) {
            return new WP_Error('silc_snooze', __('Pick a time in the next 90 days.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        if ($c->status === Status::Resolved) {
            return new WP_Error('silc_snooze', __('Reopen the conversation before snoozing it.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 409]);
        }
        $service = $this->plugin->core()->conversations();
        $fresh = $c->status === Status::Pending ? $c : $service->snooze($c)->conversation;
        $this->plugin->db()->update('conversations', ['snoozed_until' => Db::dt($until)], ['id' => (int) $c->id]);
        if ($until !== null) {
            $service->appendEvent($fresh, sprintf(
                /* translators: %s: a date and time */
                __('Snoozed until %s', 'sales-igniter-live-chat-ai-chatbot-lite'),
                wp_date(get_option('date_format') . ' ' . get_option('time_format'), $until->getTimestamp())
            ), Audience::Internal, ['key' => 'snoozed_until', 'until' => $until->format(DATE_ATOM)]);
        }

        return $fresh;
    }

    /** Wakes a snoozed conversation by hand. */
    public function wake(Conversation $c): Conversation
    {
        $this->plugin->db()->update('conversations', ['snoozed_until' => null], ['id' => (int) $c->id]);

        return $c->status === Status::Pending ? $this->plugin->core()->conversations()->reopen($c)->conversation : $c;
    }

    /** Snoozes that ran out: reopen, say so in the conversation, and tell the assignee. Returns how many woke. */
    public function wakeDue(int $max = 50): int
    {
        $db = $this->plugin->db();
        $now = Db::dt($this->plugin->clock()->now());
        $ids = $db->col(
            'SELECT id FROM ' . $db->table('conversations') . " WHERE status = 'pending' AND snoozed_until IS NOT NULL AND snoozed_until <= %s ORDER BY snoozed_until ASC LIMIT %d",
            $now,
            $max
        );
        $woke = 0;
        foreach ($ids as $id) {
            try {
                $c = $this->plugin->core()->conversations()->get((int) $id);
                $fresh = $this->wake($c);
                $this->plugin->core()->conversations()->appendEvent($fresh, __('The snooze ended', 'sales-igniter-live-chat-ai-chatbot-lite'), Audience::Internal, ['key' => 'snooze_ended']);
                if ($fresh->assigneeId !== null && $fresh->handler === Handler::Human) {
                    $this->plugin->notifier()->nudge($fresh, $fresh->assigneeId, __('Snooze ended', 'sales-igniter-live-chat-ai-chatbot-lite'), $this->plugin->notifier()->summary($fresh)['title']);
                }
                $woke++;
            } catch (Throwable $e) {
                error_log('silc: waking a snoozed conversation failed: ' . $e->getMessage()); // phpcs:ignore
            }
        }

        return $woke;
    }

    /** A snoozed conversation the visitor wrote in again is no longer snoozed. */
    public function clearSnoozeOnOpen(string $channel, string $event, array $payload): void
    {
        if ($event === 'status.changed' && str_starts_with($channel, 'conversation.') && ($payload['status'] ?? null) === 'open') {
            $this->plugin->db()->query(
                'UPDATE ' . $this->plugin->db()->table('conversations') . " SET snoozed_until = NULL WHERE public_id = %s AND status = 'open' AND snoozed_until IS NOT NULL",
                substr($channel, strlen('conversation.'))
            );
        }
    }

    // ---- reminders --------------------------------------------------------------------------------------------------

    public function remind(Conversation $c, int $userId, DateTimeImmutable $due, string $note): array|WP_Error
    {
        $now = $this->plugin->clock()->now();
        if ($due <= $now || $due > $now->modify('+365 days')) {
            return new WP_Error('silc_remind', __('Pick a time in the next year.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $db = $this->plugin->db();
        if ((int) $db->var('SELECT COUNT(*) FROM ' . $db->table('reminders') . ' WHERE user_id = %d AND done_at IS NULL', $userId) >= 200) {
            return new WP_Error('silc_remind', __('You have 200 open reminders. Clear some first.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $note = mb_substr(trim(sanitize_textarea_field($note)), 0, 500);
        $id = $db->insert('reminders', [
            'conversation_id' => (int) $c->id,
            'user_id' => $userId,
            'due_at' => Db::dt($due),
            'note' => $note !== '' ? $note : null,
            'created_at' => Db::dt($now),
        ]);
        $name = $this->plugin->operators()->name($userId);
        // The inbox shows the moment in each operator's own zone (meta `due`); the text, read anywhere else (exports,
        // email), names the site's zone (QA LC-QA-15).
        $this->plugin->core()->conversations()->appendEvent($c, sprintf(
            /* translators: 1: operator name, 2: date and time, 3: the site's time zone such as Europe/Rome */
            __('%1$s set a reminder for %2$s (%3$s)', 'sales-igniter-live-chat-ai-chatbot-lite'),
            $name,
            wp_date(get_option('date_format') . ' ' . get_option('time_format'), $due->getTimestamp()),
            self::zoneName()
        ) . ($note !== '' ? ': ' . $note : ''), Audience::Internal, [
            'key' => 'reminder_set',
            'reminder' => $id,
            'due' => $due->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'by' => $name,
            'note' => $note,
        ]);

        return $this->reminder($id) ?? [];
    }

    /** The site's time zone as people read it: "Europe/Rome", or "UTC" / "UTC+05:30" for a plain offset. */
    public static function zoneName(): string
    {
        $zone = wp_timezone_string();
        if ($zone === '+00:00' || $zone === '-00:00') {
            return 'UTC';
        }

        return $zone[0] === '+' || $zone[0] === '-' ? 'UTC' . $zone : $zone;
    }

    /** @return list<array<string, mixed>> this operator's open reminders on a conversation */
    public function reminders(Conversation $c, int $userId): array
    {
        $db = $this->plugin->db();

        return array_map([$this, 'presentReminder'], $db->rows(
            'SELECT * FROM ' . $db->table('reminders') . ' WHERE conversation_id = %d AND user_id = %d AND done_at IS NULL ORDER BY due_at ASC',
            (int) $c->id,
            $userId
        ));
    }

    public function cancelReminder(int $id, int $userId): bool
    {
        $db = $this->plugin->db();

        return $db->query('DELETE FROM ' . $db->table('reminders') . ' WHERE id = %d AND user_id = %d AND done_at IS NULL', $id, $userId) > 0;
    }

    /** Reminders that came due: a line in the conversation and a nudge to the operator. Returns how many. */
    public function remindersDue(int $max = 50): int
    {
        $db = $this->plugin->db();
        $now = $this->plugin->clock()->now();
        $rows = $db->rows(
            'SELECT * FROM ' . $db->table('reminders') . ' WHERE done_at IS NULL AND due_at <= %s ORDER BY due_at ASC LIMIT %d',
            Db::dt($now),
            $max
        );
        $sent = 0;
        foreach ($rows as $row) {
            // claim it first, so two ticks never send the same reminder
            if ($db->query('UPDATE ' . $db->table('reminders') . ' SET done_at = %s WHERE id = %d AND done_at IS NULL', Db::dt($now), (int) $row['id']) === 0) {
                continue;
            }
            try {
                $c = $this->plugin->core()->conversations()->get((int) $row['conversation_id']);
                $user = (int) $row['user_id'];
                $note = (string) ($row['note'] ?? '');
                $this->plugin->core()->conversations()->appendEvent($c, sprintf(
                    /* translators: %s: operator name */
                    __('Reminder for %s', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    $this->plugin->operators()->name($user)
                ) . ($note !== '' ? ': ' . $note : ''), Audience::Internal, ['key' => 'reminder', 'reminder' => (int) $row['id'], 'user' => $user]);
                $name = $this->plugin->notifier()->summary($c)['title'];
                /* translators: %s: text filled in by the plugin. */
                $this->plugin->notifier()->nudge($c, $user, sprintf(__('Reminder: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), $name), $note !== '' ? $note : __('You asked to be reminded about this conversation.', 'sales-igniter-live-chat-ai-chatbot-lite'));
                $sent++;
            } catch (Throwable $e) {
                error_log('silc: a reminder failed: ' . $e->getMessage()); // phpcs:ignore
            }
        }

        return $sent;
    }

    /** @return array<string, mixed>|null */
    private function reminder(int $id): ?array
    {
        $db = $this->plugin->db();
        $row = $db->row('SELECT * FROM ' . $db->table('reminders') . ' WHERE id = %d', $id);

        return $row === null ? null : $this->presentReminder($row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function presentReminder(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'dueAt' => \SalesIgniter\LiveChat\Chat\Present::time(Db::date($row['due_at'])),
            'note' => $row['note'] !== null ? (string) $row['note'] : '',
        ];
    }

    // ---- the next operator ------------------------------------------------------------------------------------------

    /**
     * Chats whose assignee went away or offline while the visitor waits for a reply: after
     * `routing.reassign_minutes` (0: never) they move to an operator who is online (the same group first), once per
     * waiting stretch. Returns how many moved.
     */
    public function reassignStale(int $max = 20): int
    {
        $minutes = $this->plugin->settings()->int('routing.reassign_minutes');
        if ($minutes <= 0) {
            return 0;
        }
        $db = $this->plugin->db();
        $c = $db->table('conversations');
        $m = $db->table('messages');
        $now = $this->plugin->clock()->now();
        $cutoff = Db::dt($now->modify('-' . $minutes . ' minutes'));
        // the visitor wrote last (public), long enough ago, and nobody moved the chat since
        $rows = $db->rows(
            "SELECT c.id, c.assignee_id FROM $c c JOIN $m m ON m.conversation_id = c.id AND m.seq = (
                 SELECT MAX(x.seq) FROM $m x WHERE x.conversation_id = c.id AND x.audience = 'public' AND x.author <> 'system')
              WHERE c.status = 'open' AND c.handler = 'human' AND c.assignee_id IS NOT NULL AND c.last_channel = 'chat'
                AND m.author = 'contact' AND m.created_at <= %s AND m.created_at >= %s
                AND (c.reassigned_at IS NULL OR c.reassigned_at < m.created_at)
              ORDER BY m.created_at ASC LIMIT %d",
            $cutoff,
            Db::dt($now->modify('-1 day')),
            $max
        );
        $operators = $this->plugin->operators();
        $moved = 0;
        foreach ($rows as $row) {
            $from = (int) $row['assignee_id'];
            if ($operators->status($from) === OperatorAvailability::ONLINE) {
                continue; // they are here, just busy: leave it with them
            }
            $group = $this->plugin->routing()->groupOf((int) $row['id']);
            $strategy = $this->plugin->settings()->string('routing.assign_strategy');
            $to = $operators->pick($strategy === 'none' ? 'round_robin' : $strategy, $group, [$from])
                ?? ($group !== null ? $operators->pick($strategy === 'none' ? 'round_robin' : $strategy, null, [$from]) : null);
            $db->update('conversations', ['reassigned_at' => Db::dt($now)], ['id' => (int) $row['id']]);
            if ($to === null) {
                continue;
            }
            try {
                $conversation = $this->plugin->core()->conversations()->get((int) $row['id']);
                $changed = $this->plugin->core()->conversations()->assign($conversation, $to, $operators->name($to));
                $this->plugin->core()->conversations()->appendEvent($changed->conversation, sprintf(
                    /* translators: 1: operator who was away, 2: minutes, 3: new operator */
                    __('%1$s was away and the visitor waited %2$d minutes, so the chat moved to %3$s', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    $operators->name($from),
                    $minutes,
                    $operators->name($to)
                ), Audience::Internal, ['key' => 'reassigned', 'from' => $from, 'to' => $to]);
                /* translators: %s: text filled in by the plugin. */
                $this->plugin->notifier()->nudge($changed->conversation, $to, sprintf(__('%s needs a reply', 'sales-igniter-live-chat-ai-chatbot-lite'), $this->plugin->notifier()->summary($changed->conversation)['title']), __('This chat moved to you: its operator is away.', 'sales-igniter-live-chat-ai-chatbot-lite'));
                $moved++;
            } catch (Throwable $e) {
                error_log('silc: moving a chat to the next operator failed: ' . $e->getMessage()); // phpcs:ignore
            }
        }

        return $moved;
    }

    // ---- the visitor's rating ---------------------------------------------------------------------------------------

    /** 'good' or 'bad', with an optional comment; changeable for 7 days after the chat closed. */
    public function rate(Conversation $c, string $rating, string $comment, string $who): array|WP_Error
    {
        $words = (array) apply_filters('silc_rating_words', [
            'always' => false,
            'closed' => __('This chat can’t be rated now.', 'sales-igniter-live-chat-ai-chatbot-lite'),
            /* translators: %s: visitor name */
            'good' => __('%s rated the chat: good', 'sales-igniter-live-chat-ai-chatbot-lite'),
            /* translators: %s: visitor name */
            'bad' => __('%s rated the chat: bad', 'sales-igniter-live-chat-ai-chatbot-lite'),
        ], $c);
        if (! $words['always'] && ! $this->plugin->settings()->bool('csat.enabled')) {
            return new WP_Error('silc_rating', __('Ratings are switched off.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 409]);
        }
        if (! in_array($rating, ['good', 'bad'], true)) {
            return new WP_Error('silc_rating', __('Pick good or bad.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $resolvedAt = $c->resolvedAt;
        if ($c->status !== Status::Resolved || ($resolvedAt !== null && $resolvedAt < $this->plugin->clock()->now()->modify('-7 days'))) {
            return new WP_Error('silc_rating', (string) $words['closed'], ['status' => 409]);
        }
        $comment = mb_substr(trim(sanitize_textarea_field($comment)), 0, 1000);
        $db = $this->plugin->db();
        $before = $db->row('SELECT rating, rating_comment FROM ' . $db->table('conversations') . ' WHERE id = %d', (int) $c->id) ?? [];
        $value = $rating === 'good' ? 5 : 1;
        if ((int) ($before['rating'] ?? 0) === $value && (string) ($before['rating_comment'] ?? '') === $comment) {
            return ['rating' => $rating, 'comment' => $comment];
        }
        $db->update('conversations', ['rating' => $value, 'rating_comment' => $comment !== '' ? $comment : null, 'rated_at' => Db::dt($this->plugin->clock()->now())], ['id' => (int) $c->id]);
        $line = sprintf((string) $words[$rating], $who);
        $this->plugin->core()->conversations()->appendEvent($c, $line . ($comment !== '' ? ' (“' . $comment . '”)' : ''), Audience::Internal, ['key' => 'rating', 'rating' => $rating]);
        $this->plugin->outbox()->publish(\Silc\Vendor\SalesIgniter\ConversationCore\Realtime\Events::OPERATORS, 'conversation.changed', ['id' => $c->publicId]);

        return ['rating' => $rating, 'comment' => $comment];
    }

    /**
     * Ratings over the last N days: good, bad and the share of good.
     *
     * @return array{good: int, bad: int, rate: ?float, days: int}
     */
    public function csat(int $days = 30): array
    {
        $db = $this->plugin->db();
        $row = $db->row(
            'SELECT SUM(rating >= 4) AS good, SUM(rating <= 2) AS bad FROM ' . $db->table('conversations') . ' WHERE rating IS NOT NULL AND rated_at >= %s',
            Db::dt($this->plugin->clock()->now()->modify('-' . $days . ' days'))
        ) ?? [];
        $good = (int) ($row['good'] ?? 0);
        $bad = (int) ($row['bad'] ?? 0);

        return ['good' => $good, 'bad' => $bad, 'rate' => $good + $bad > 0 ? round($good / ($good + $bad), 3) : null, 'days' => $days];
    }

    /** @return array{rating: string|null, comment: string|null} */
    public function ratingOf(int $conversationId): array
    {
        $db = $this->plugin->db();
        $row = $db->row('SELECT rating, rating_comment FROM ' . $db->table('conversations') . ' WHERE id = %d', $conversationId) ?? [];
        $value = isset($row['rating']) ? (int) $row['rating'] : 0;

        return [
            'rating' => $value === 0 ? null : ($value >= 4 ? 'good' : 'bad'),
            'comment' => isset($row['rating_comment']) ? (string) $row['rating_comment'] : null,
        ];
    }
}
