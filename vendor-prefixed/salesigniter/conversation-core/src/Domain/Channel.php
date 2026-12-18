<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/** Where a message was written or delivered: chat, email, an internal note, or a system event (CORE-SPEC §4.1). */
enum Channel: string
{
    case Chat = 'chat';
    case Email = 'email';
    case Note = 'note';
    case Event = 'event';
}
