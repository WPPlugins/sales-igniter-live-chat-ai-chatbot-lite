<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore;

use Silc\Vendor\SalesIgniter\ConversationCore\Conversations\Changed;

/** What one `ChatCore::tick()` did. */
class ChatTickReport
{
    /** @param list<Changed> $liveWaitsExpired */
    public function __construct(
        public readonly bool $skipped = false,
        public readonly array $liveWaitsExpired = [],
    ) {
    }
}
