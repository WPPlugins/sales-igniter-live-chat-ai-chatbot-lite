<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

use DateTimeImmutable;

/**
 * A person reachable by chat and/or email (CORE-SPEC §4.1). `primaryEmail` may be only claimed (typed by someone):
 * it is verified when `emailVerifiedAt` is set. A merged contact points at its survivor through `mergedIntoId`.
 */
final class Contact
{
    use Immutable;

    /** @param array<string, mixed> $data platform extras (json) */
    public function __construct(
        public readonly ?int $id,
        public readonly string $publicId,
        public readonly ?string $name = null,
        public readonly ?string $primaryEmail = null,
        public readonly ?DateTimeImmutable $emailVerifiedAt = null,
        public readonly ?string $locale = null,
        public readonly ?string $timezone = null,
        public readonly ?int $mergedIntoId = null,
        public readonly ?DateTimeImmutable $blockedAt = null,
        public readonly array $data = [],
        public readonly ?DateTimeImmutable $createdAt = null,
        public readonly ?DateTimeImmutable $updatedAt = null,
        public readonly ?DateTimeImmutable $lastSeenAt = null,
    ) {
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->primaryEmail !== null && $this->emailVerifiedAt !== null;
    }

    public function isBlocked(): bool
    {
        return $this->blockedAt !== null;
    }

    public function isMerged(): bool
    {
        return $this->mergedIntoId !== null;
    }
}
