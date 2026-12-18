<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Conversations;

/**
 * Told about every message and state change after it is stored (Help Desk keeps its SLA timers with it). Runs after the
 * change committed; an observer that throws is logged and skipped, never undoing the change.
 */
interface ConversationObserver
{
    public function posted(Posted $posted): void;

    public function changed(Changed $changed): void;
}
