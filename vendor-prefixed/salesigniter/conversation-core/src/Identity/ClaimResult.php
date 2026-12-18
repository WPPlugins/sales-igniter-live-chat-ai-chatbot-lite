<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;

/** A typed address was recorded. `possibleDuplicateOf` = another contact with that address verified (operators may merge). */
final class ClaimResult
{
    public function __construct(
        public readonly Contact $contact,
        public readonly ?Contact $possibleDuplicateOf = null,
    ) {
    }
}
