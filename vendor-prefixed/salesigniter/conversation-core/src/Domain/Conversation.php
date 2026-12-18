<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

use DateTimeImmutable;

/**
 * One thread on any channel (CORE-SPEC §4.1). The reply token itself is never stored: only its sha256 and a
 * 4-character prefix for lookup. `emailOptOut` is set by "Stop emailing me about this conversation" (chat only).
 */
final class Conversation
{
    use Immutable;

    public function __construct(
        public readonly ?int $id,
        public readonly string $publicId,
        public readonly ?int $contactId,
        public readonly ?int $originDeviceId,
        public readonly Status $status,
        public readonly Handler $handler,
        public readonly string $ref,
        public readonly ?int $assigneeId = null,
        public readonly ?string $aiAgent = null,
        public readonly ?string $subject = null,
        public readonly ?string $replyTokenHash = null,
        public readonly ?string $replyTokenPrefix = null,
        public readonly Channel $lastChannel = Channel::Chat,
        public readonly ?string $emailRootMessageId = null,
        public readonly int $contactLastReadSeq = 0,
        public readonly int $lastEmailedSeq = 0,
        public readonly ?DateTimeImmutable $emailDueAt = null,
        public readonly ?DateTimeImmutable $liveWaitUntil = null,
        public readonly bool $emailOptOut = false,
        public readonly ?DateTimeImmutable $createdAt = null,
        public readonly ?DateTimeImmutable $lastMessageAt = null,
        public readonly ?DateTimeImmutable $resolvedAt = null,
        public readonly ?DateTimeImmutable $transcriptDueAt = null,
        public readonly ?DateTimeImmutable $aiStepInAt = null,
        public readonly bool $aiStepInExtended = false,
        public readonly bool $aiSteppedIn = false,
    ) {
    }

    public function state(): ConversationState
    {
        return new ConversationState($this->status, $this->handler, $this->assigneeId, $this->liveWaitUntil, $this->aiStepInAt, $this->aiStepInExtended, $this->aiSteppedIn);
    }

    public function withState(ConversationState $state, ?DateTimeImmutable $now = null): self
    {
        $resolvedAt = $this->resolvedAt;
        if ($state->status === Status::Resolved && $this->status !== Status::Resolved) {
            $resolvedAt = $now ?? new DateTimeImmutable();
        } elseif ($state->status !== Status::Resolved) {
            $resolvedAt = null;
        }

        return $this->with([
            'status' => $state->status,
            'handler' => $state->handler,
            'assigneeId' => $state->assigneeId,
            'liveWaitUntil' => $state->liveWaitUntil,
            'aiStepInAt' => $state->aiStepInAt,
            'aiStepInExtended' => $state->aiStepInExtended,
            'aiSteppedIn' => $state->aiSteppedIn,
            'resolvedAt' => $resolvedAt,
        ]);
    }

    public function requireId(): int
    {
        if ($this->id === null) {
            throw new \LogicException('The conversation is not stored yet.');
        }

        return $this->id;
    }
}
