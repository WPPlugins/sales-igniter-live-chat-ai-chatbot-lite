<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use DateTimeImmutable;

/** What a valid Continue-in-chat link says: this conversation, this contact, until then. */
final class LinkClaims
{
    public function __construct(
        public readonly string $conversationPublicId,
        public readonly string $contactPublicId,
        public readonly DateTimeImmutable $expiresAt,
    ) {
    }
}
