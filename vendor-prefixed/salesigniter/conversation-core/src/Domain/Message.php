<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

use DateTimeImmutable;

/**
 * Every message and event of a conversation (CORE-SPEC §4.1). `seq` is assigned by the store, gap-free per
 * conversation. Flagged inbound emails (a reply token used by a different sender) are stored with the internal
 * audience and `meta['flag'] = 'sender_mismatch'` until an operator accepts them.
 */
final class Message
{
    use Immutable;

    public const FLAG_SENDER_MISMATCH = 'sender_mismatch';

    /** A flagged email an operator accepted; its text was posted again as the contact's message. */
    public const FLAG_SENDER_MISMATCH_ACCEPTED = 'sender_mismatch_accepted';

    /**
     * 0.5: likely secrets in an inbound email (`Vault\SecretScanner`): `{kinds: list<string>, count: int, state}`,
     * never a value. `state` is `flagged` until staff choose, then `moved` (saved to Secure details and removed from
     * the message, `Vault\MessageScrubber`) or `kept`.
     */
    public const META_SECRETS = 'secrets';

    public const SECRETS_FLAGGED = 'flagged';

    public const SECRETS_MOVED = 'moved';

    public const SECRETS_KEPT = 'kept';

    /** @param array<string, mixed> $meta */
    public function __construct(
        public readonly ?int $id,
        public readonly int $conversationId,
        public readonly int $seq,
        public readonly Author $author,
        public readonly Channel $channel,
        public readonly Audience $audience,
        public readonly string $bodyText,
        public readonly Delivery $delivery,
        public readonly ?int $authorId = null,
        public readonly ?string $bodyHtml = null,
        public readonly array $meta = [],
        public readonly ?DeliveredVia $deliveredVia = null,
        public readonly ?DateTimeImmutable $readAt = null,
        public readonly ?string $emailMessageId = null,
        public readonly ?string $emailInReplyTo = null,
        public readonly ?int $inboundId = null,
        public readonly ?DateTimeImmutable $createdAt = null,
    ) {
    }

    /** A public message written by an operator or the AI: the kind that is delivered to the contact. */
    public function isOutgoing(): bool
    {
        return $this->audience === Audience::Public
            && ($this->author === Author::Operator || $this->author === Author::Ai);
    }

    public function isFromContact(): bool
    {
        return $this->author === Author::Contact;
    }

    public function isVisibleToContact(): bool
    {
        return $this->audience === Audience::Public;
    }

    /** `flagged`, `moved` or `kept` when inbound mail found likely secrets in this message, else null. */
    public function secretsState(): ?string
    {
        $secrets = $this->meta[self::META_SECRETS] ?? null;

        return is_array($secrets) && is_string($secrets['state'] ?? null) ? $secrets['state'] : null;
    }

    public function flag(): ?string
    {
        $flag = $this->meta['flag'] ?? null;

        return is_string($flag) ? $flag : null;
    }
}
