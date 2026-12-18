<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/** Conversation status (CORE-SPEC §4.2): open, pending (waiting on the contact, snoozed) or resolved. */
enum Status: string
{
    case Open = 'open';
    case Pending = 'pending';
    case Resolved = 'resolved';
}
