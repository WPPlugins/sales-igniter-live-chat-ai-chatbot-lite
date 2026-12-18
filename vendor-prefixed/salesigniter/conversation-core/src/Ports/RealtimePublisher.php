<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

/**
 * Publishes ids, sequence numbers and states (never message text) on a logical channel: `conversation.{public_id}`
 * or `operators` (CORE-SPEC §9). Platforms map the names to their own (WordPress: `private-silc.…`).
 */
interface RealtimePublisher
{
    /** @param array<string, scalar|null|array<array-key, scalar|null>> $payload */
    public function publish(string $channel, string $event, array $payload): void;
}
