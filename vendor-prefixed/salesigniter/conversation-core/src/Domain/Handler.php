<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/** Who handles an open conversation: the AI agent, a person, or nobody yet. */
enum Handler: string
{
    case Ai = 'ai';
    case Human = 'human';
    case Unassigned = 'unassigned';
}
