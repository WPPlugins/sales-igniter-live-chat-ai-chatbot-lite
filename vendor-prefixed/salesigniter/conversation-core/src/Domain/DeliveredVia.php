<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/** How a message reached the contact. */
enum DeliveredVia: string
{
    case Chat = 'chat';
    case Email = 'email';
    case ChatAndEmail = 'chat+email';
}
