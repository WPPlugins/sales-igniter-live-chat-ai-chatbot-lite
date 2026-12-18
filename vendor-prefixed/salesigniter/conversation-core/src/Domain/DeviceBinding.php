<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

use DateTimeImmutable;

/**
 * What a device may see (CORE-SPEC §4.1, §7.3). A binding with a conversation id is a link grant for that one
 * conversation; without one it covers every conversation of the contact (proofs login, code, shopify).
 */
final class DeviceBinding
{
    use Immutable;

    public function __construct(
        public readonly ?int $id,
        public readonly int $deviceId,
        public readonly int $contactId,
        public readonly ProofKind $proof,
        public readonly ?int $conversationId = null,
        public readonly ?DateTimeImmutable $createdAt = null,
        public readonly ?DateTimeImmutable $expiresAt = null,
    ) {
    }

    public function isActive(DateTimeImmutable $now): bool
    {
        return $this->expiresAt === null || $this->expiresAt > $now;
    }

    /** A login, code or shopify binding opens the contact's whole history; a link grant opens one conversation. */
    public function coversContact(): bool
    {
        return $this->conversationId === null
            && in_array($this->proof, [ProofKind::Login, ProofKind::Code, ProofKind::Shopify], true);
    }
}
