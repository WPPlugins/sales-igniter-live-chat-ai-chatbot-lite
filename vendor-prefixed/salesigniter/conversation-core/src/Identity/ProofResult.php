<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;

/**
 * The outcome of a proof: the contact the device now belongs to, the contact merged into it (if any), and
 * `offerCodeFor` when a logged-in user's account email matches another contact (offer "Show my earlier
 * conversations" with an emailed code).
 *
 * `sameEmailContactId` (0.5.5): a code proved an address that another contact had only typed (a chat in another
 * browser, or an account whose email nobody confirmed). That record is not joined: whoever typed the address may not
 * own the mailbox. Staff see the two as the same email; they join on their own once the other record proves the address
 * too (the code in that browser, or signing in to that account on this browser). The platform may tell the visitor so
 * (`Contacts::proofSummary()->accounts` says whether the other record is an account).
 */
final class ProofResult
{
    public function __construct(
        public readonly Contact $contact,
        public readonly Device $device,
        public readonly ?int $mergedContactId = null,
        public readonly ?string $offerCodeFor = null,
        public readonly ?int $sameEmailContactId = null,
    ) {
    }
}
