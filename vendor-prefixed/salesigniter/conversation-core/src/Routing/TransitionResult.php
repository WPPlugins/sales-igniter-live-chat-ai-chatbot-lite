<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Routing;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ConversationState;

/**
 * What a transition decided: the new state, the system messages to append (in order), and signals for the
 * platform (`escalate`: the live wait ran out, tell the team / open a ticket; `nobody_available`: no operator was
 * free when the contact asked for one; `ai_stepped_in`: the AI stepped in for a person who didn't reply in time, so
 * the platform lets it answer). A `quiet` change (a deadline armed or moved) is stored but not published.
 */
final class TransitionResult
{
    public const SIGNAL_ESCALATE = 'escalate';

    public const SIGNAL_NOBODY_AVAILABLE = 'nobody_available';

    public const SIGNAL_AI_STEPPED_IN = 'ai_stepped_in';

    /**
     * @param list<SystemMessage> $messages
     * @param list<string> $signals
     */
    public function __construct(
        public readonly ConversationState $state,
        public readonly bool $changed,
        public readonly array $messages = [],
        public readonly array $signals = [],
        public readonly bool $quiet = false,
    ) {
    }

    public static function unchanged(ConversationState $state): self
    {
        return new self($state, false);
    }

    /** Stored, but nothing anyone sees changed: no system message, no realtime event. */
    public static function quiet(ConversationState $state): self
    {
        return new self($state, true, [], [], true);
    }

    public function has(string $signal): bool
    {
        return in_array($signal, $this->signals, true);
    }
}
