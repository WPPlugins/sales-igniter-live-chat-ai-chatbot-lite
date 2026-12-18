<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Conversations;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\TransitionResult;

/** The outcome of a state change: the stored conversation, the transition and the system messages appended. */
final class Changed
{
    /** @param list<Message> $messages */
    public function __construct(
        public readonly Conversation $conversation,
        public readonly TransitionResult $result,
        public readonly array $messages = [],
    ) {
    }

    public function changed(): bool
    {
        return $this->result->changed;
    }
}
