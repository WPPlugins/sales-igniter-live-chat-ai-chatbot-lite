<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/** How a device or address was proven (CORE-SPEC §7.1). Only login, code, link and shopify bind a device. */
enum ProofKind: string
{
    case Claimed = 'claimed';
    case Login = 'login';
    case Code = 'code';
    case Link = 'link';
    case Dmarc = 'dmarc';
    case Shopify = 'shopify';
}
