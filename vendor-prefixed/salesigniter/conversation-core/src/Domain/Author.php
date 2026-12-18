<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/** Who wrote a message. */
enum Author: string
{
    case Contact = 'contact';
    case Operator = 'operator';
    case Ai = 'ai';
    case System = 'system';
}
