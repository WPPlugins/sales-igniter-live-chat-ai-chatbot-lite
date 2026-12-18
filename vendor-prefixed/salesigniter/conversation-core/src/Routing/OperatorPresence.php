<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Routing;

use DateTimeImmutable;

/** One operator's availability inputs: the toggle, the app heartbeat, activity and load. */
final class OperatorPresence
{
    /** @param list<string> $groups */
    public function __construct(
        public readonly int $operatorId,
        public readonly bool $toggleOn,
        public readonly ?DateTimeImmutable $lastHeartbeatAt,
        public readonly ?DateTimeImmutable $lastActivityAt = null,
        public readonly int $maxChats = 0,
        public readonly int $activeChats = 0,
        public readonly array $groups = [],
        public readonly ?DateTimeImmutable $lastAssignedAt = null,
    ) {
    }
}
