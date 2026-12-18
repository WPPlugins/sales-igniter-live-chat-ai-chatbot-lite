<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

use DateTimeImmutable;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;

/**
 * Is the contact live in chat for this conversation: did any device that may see it beat in the last
 * `presence.live_seconds`? The core ships `Identity\DevicePresence` (device `last_seen_at`), which platforms may
 * use as is. Contract: `Testing\Contract\PresenceReaderContract`.
 */
interface PresenceReader
{
    public function isLive(Conversation $conversation, DateTimeImmutable $now, int $liveSeconds): bool;

    public function lastSeenAt(Conversation $conversation): ?DateTimeImmutable;
}
