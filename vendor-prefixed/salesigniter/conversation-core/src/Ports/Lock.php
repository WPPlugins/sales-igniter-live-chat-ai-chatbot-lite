<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

/** A named lock shared by every process of the platform (digest runner, IMAP poller). */
interface Lock
{
    /** True when this process now holds the lock; false when another holder has it. The TTL frees a crashed holder. */
    public function acquire(string $name, int $ttlSeconds): bool;

    public function release(string $name): void;
}
