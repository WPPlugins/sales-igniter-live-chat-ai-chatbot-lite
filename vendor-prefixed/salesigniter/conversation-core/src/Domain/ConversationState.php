<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

use DateTimeImmutable;

/**
 * The two-field conversation state (CORE-SPEC §4.2): status × handler, plus the assignee and the live-wait deadline
 * set when the contact asked for a person and an operator was available.
 *
 * The AI step-in (0.3): while a person is online but silent, `aiStepInAt` is when the AI steps in unless a person
 * replies first; `aiStepInExtended` says the deadline was moved once for a typing operator; `aiSteppedIn` says the
 * AI is helping in the meantime. The handler and assignee stay as they are, so the chat stays in the person's queue.
 */
final class ConversationState
{
    use Immutable;

    public function __construct(
        public readonly Status $status,
        public readonly Handler $handler,
        public readonly ?int $assigneeId = null,
        public readonly ?DateTimeImmutable $liveWaitUntil = null,
        public readonly ?DateTimeImmutable $aiStepInAt = null,
        public readonly bool $aiStepInExtended = false,
        public readonly bool $aiSteppedIn = false,
    ) {
    }

    public static function open(Handler $handler, ?int $assigneeId = null): self
    {
        return new self(Status::Open, $handler, $handler === Handler::Human ? $assigneeId : null);
    }

    public function isOpen(): bool
    {
        return $this->status === Status::Open;
    }

    public function isResolved(): bool
    {
        return $this->status === Status::Resolved;
    }

    /** Open and handled by the AI agent: the only state in which the AI may answer (TurnGuard). */
    public function isAiHandled(): bool
    {
        return $this->status === Status::Open && $this->handler === Handler::Ai;
    }

    /**
     * The AI may write: the conversation is the AI's, or the AI stepped in while a person is awaited (TurnGuard).
     */
    public function aiMayAnswer(): bool
    {
        return $this->isAiHandled() || ($this->status === Status::Open && $this->aiSteppedIn);
    }

    /** The step-in deadline is armed and has passed (a person is awaited and nobody replied in time). */
    public function aiStepInDue(DateTimeImmutable $now): bool
    {
        return $this->status === Status::Open
            && $this->handler !== Handler::Ai
            && ! $this->aiSteppedIn
            && $this->aiStepInAt !== null
            && $this->aiStepInAt <= $now;
    }

    /** The same state without any AI step-in (a person replied, the chat closed or went back to the AI). */
    public function withoutAiStepIn(): self
    {
        return $this->with(['aiStepInAt' => null, 'aiStepInExtended' => false, 'aiSteppedIn' => false]);
    }

    public function hasAiStepIn(): bool
    {
        return $this->aiStepInAt !== null || $this->aiStepInExtended || $this->aiSteppedIn;
    }

    public function isHumanHandled(): bool
    {
        return $this->status === Status::Open && $this->handler === Handler::Human;
    }

    /** The contact asked for a person and the live wait is still running. */
    public function isWaitingLive(DateTimeImmutable $now): bool
    {
        return $this->status === Status::Open
            && $this->handler === Handler::Unassigned
            && $this->liveWaitUntil !== null
            && $this->liveWaitUntil > $now;
    }

    public function equals(self $other): bool
    {
        return $this->status === $other->status
            && $this->handler === $other->handler
            && $this->assigneeId === $other->assigneeId
            && $this->liveWaitUntil?->getTimestamp() === $other->liveWaitUntil?->getTimestamp()
            && $this->aiStepInAt?->getTimestamp() === $other->aiStepInAt?->getTimestamp()
            && $this->aiStepInExtended === $other->aiStepInExtended
            && $this->aiSteppedIn === $other->aiSteppedIn;
    }

    /** The simplified status mapping (CORE-SPEC §4.2): bot, waiting, human, closed. */
    public function legacyStatus(): string
    {
        if ($this->status === Status::Resolved) {
            return 'closed';
        }

        return match ($this->handler) {
            Handler::Ai => 'bot',
            Handler::Human => 'human',
            Handler::Unassigned => 'waiting',
        };
    }

    public static function fromLegacyStatus(string $legacy, ?int $assigneeId = null, ?DateTimeImmutable $liveWaitUntil = null): self
    {
        return match ($legacy) {
            'bot' => new self(Status::Open, Handler::Ai),
            'human' => new self(Status::Open, Handler::Human, $assigneeId),
            'waiting' => new self(Status::Open, Handler::Unassigned, null, $liveWaitUntil),
            'closed' => new self(Status::Resolved, Handler::Unassigned),
            default => throw new \InvalidArgumentException('Unknown legacy status ' . $legacy),
        };
    }
}
