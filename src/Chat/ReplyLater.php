<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Data\DbRead;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Channel;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Status;
use Throwable;

/**
 * "Reply later": the visitor asked for a person ("Talk to a person", or the AI's hand-over) and nobody can answer live.
 * Either nobody was available at that moment, or nobody joined before the live wait ran out. The reply comes later,
 * so the chat asks for their email (the widget's email card) and the "message left" email to the team counts the chat
 * as waiting even when the AI wrote last.
 *
 * It ends when a person joins or is assigned, the AI takes the chat back, the chat closes, or the visitor asks again
 * while someone is online (a new live wait). The routing lines in the conversation tell which happened last: the core
 * writes one for each of these (`Routing\Texts` keys, kept in the message meta).
 */
final class ReplyLater
{
    /** Routing lines after which the reply comes later. */
    public const LATER = ['nobody_available', 'nobody_available_no_email', 'live_wait_expired', 'live_wait_expired_no_email'];

    /** Routing lines that end it. */
    public const ENDS = ['asked_for_person', 'joined', 'assigned', 'unassigned', 'assistant_back', 'closed'];

    /** How many of the newest system lines are read: routing lines are few, and other lines are skipped. */
    private const LOOK_BACK = 30;

    public function __construct(private readonly Db $db)
    {
    }

    /** Whether the reply to this chat comes later. Reads the database only for an open chat waiting for a person. */
    public function is(Conversation $conversation): bool
    {
        if (! self::waiting($conversation)) {
            return false;
        }
        try {
            $rows = $this->db->rows(
                'SELECT meta FROM ' . $this->db->table('messages') . " WHERE conversation_id = %d AND author = 'system' AND deleted_at IS NULL ORDER BY seq DESC LIMIT %d",
                (int) $conversation->id,
                self::LOOK_BACK
            );
        } catch (Throwable $e) {
            DbRead::caught('ReplyLater::is', $e);

            return false;
        }

        return self::decide(array_map(static function (array $row): ?string {
            $meta = json_decode((string) ($row['meta'] ?? ''), true);

            return is_array($meta) && is_string($meta['key'] ?? null) ? $meta['key'] : null;
        }, $rows));
    }

    /** An open chat waiting for a person, with no live wait running: the only state "reply later" can be in. */
    public static function waiting(Conversation $conversation): bool
    {
        return $conversation->id !== null
            && $conversation->status === Status::Open
            && $conversation->handler === Handler::Unassigned
            && $conversation->liveWaitUntil === null
            && $conversation->lastChannel === Channel::Chat;
    }

    /**
     * The newest routing line decides; other lines are skipped.
     *
     * @param iterable<string|null> $keys the system lines' keys, newest first
     */
    public static function decide(iterable $keys): bool
    {
        foreach ($keys as $key) {
            if (in_array($key, self::LATER, true)) {
                return true;
            }
            if (in_array($key, self::ENDS, true)) {
                return false;
            }
        }

        return false;
    }
}
