<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

use DateTimeImmutable;

/** One browser or widget install, known by a hashed random token (WordPress: `silc_visitors`). */
final class Device
{
    use Immutable;

    public function __construct(
        public readonly ?int $id,
        public readonly string $tokenHash,
        public readonly ?int $contactId,
        public readonly DateTimeImmutable $firstSeenAt,
        public readonly DateTimeImmutable $lastSeenAt,
    ) {
    }
}
