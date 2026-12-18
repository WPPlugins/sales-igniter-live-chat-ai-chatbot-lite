<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Routing;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ConversationState;

/**
 * The AI answers only while the conversation is open and handled by the AI, or while it stepped in for a person who
 * didn't reply in time (0.3). Checked before the AI starts and again, on a fresh read inside the transaction, before
 * its message is saved: a take-over mid-answer always wins.
 */
final class TurnGuard
{
    public function mayAiAnswer(ConversationState $state): bool
    {
        return $state->aiMayAnswer();
    }
}
