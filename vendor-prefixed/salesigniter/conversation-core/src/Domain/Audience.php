<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/** Who may see a message: everyone in the conversation, operators only (notes), or the AI agent only. */
enum Audience: string
{
    case Public = 'public';
    case Internal = 'internal';
    case Agent = 'agent';
}
