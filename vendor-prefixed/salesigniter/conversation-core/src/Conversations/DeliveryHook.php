<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Conversations;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;

/**
 * Where continuity plugs into the conversation service: after every outgoing (public operator/AI) message and after
 * the contact's read cursor moves. Implemented by `Continuity\DeliveryPlanner`.
 */
interface DeliveryHook
{
    /** @param string $sendAs `auto`, `chat` (chat only) or `email_now` */
    public function afterOutgoing(Conversation $conversation, Message $message, string $sendAs): Conversation;

    public function afterRead(Conversation $conversation): Conversation;

    /** Could a reply reach this contact by email now? Promises to the contact ask this, so it matches what is sent. */
    public function canEmail(Conversation $conversation): bool;
}
