<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

use DateTimeImmutable;

/** One way to recognise a contact: an email address, a WordPress user, a Shopify staff user… unique per (kind, value). */
final class ContactIdentity
{
    use Immutable;

    public function __construct(
        public readonly ?int $id,
        public readonly int $contactId,
        public readonly IdentityKind $kind,
        public readonly string $value,
        public readonly ?DateTimeImmutable $verifiedAt = null,
        public readonly ?ProofKind $proof = null,
        public readonly ?DateTimeImmutable $createdAt = null,
    ) {
    }

    public function isVerified(): bool
    {
        return $this->verifiedAt !== null;
    }
}
