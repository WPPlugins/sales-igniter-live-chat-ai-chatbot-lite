<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Inbox;

use SalesIgniter\LiveChat\Capabilities;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;

/**
 * Which conversations an operator sees (PLAN §12): `silc_manage_chats` sees everything; a chat operator sees
 * unassigned chats, chats the AI handles and their own, not a colleague's.
 */
final class Access
{
    public static function canSee(int $userId, Conversation $c): bool
    {
        if (user_can($userId, Capabilities::MANAGE_CHATS)) {
            return true;
        }

        return $c->assigneeId === null || $c->assigneeId === $userId || $c->handler !== Handler::Human;
    }

    /** SQL condition (alias `c`) for the conversations a user may list. */
    public static function sql(int $userId): string
    {
        if (user_can($userId, Capabilities::MANAGE_CHATS)) {
            return '1=1';
        }

        return sprintf("(c.assignee_id IS NULL OR c.assignee_id = %d OR c.handler <> 'human')", $userId);
    }

    /** Taking or assigning a chat someone else holds is reassigning, which needs `silc_manage_chats`. */
    public static function canAssign(int $userId, Conversation $c, ?int $to): bool
    {
        if (user_can($userId, Capabilities::MANAGE_CHATS)) {
            return true;
        }
        $heldByOther = $c->handler === Handler::Human && $c->assigneeId !== null && $c->assigneeId !== $userId;

        return ! $heldByOther && ($to === null ? $c->assigneeId === $userId : true);
    }
}
