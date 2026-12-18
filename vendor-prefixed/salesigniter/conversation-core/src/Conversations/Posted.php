<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Conversations;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\TransitionResult;

/** A posted message, the conversation after it, and any system lines a state change added before it. */
final class Posted
{
    /** @param list<Message> $systemMessages */
    public function __construct(
        public readonly Conversation $conversation,
        public readonly Message $message,
        public readonly array $systemMessages = [],
        public readonly ?TransitionResult $transition = null,
    ) {
    }
}
