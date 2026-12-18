<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ContactIdentity;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\IdentityKind;

/**
 * Merge rules (CORE-SPEC §7.2) as pure decisions. Contacts merge only on proof: the same verified email, or a device
 * proving a second contact. A typed address never merges anything; it can only suggest "possibly the same person".
 */
final class MergeRules
{
    /**
     * The older contact survives (created first, then the lower id).
     *
     * @return array{0: Contact, 1: Contact} [survivor, merged]
     */
    public function survivor(Contact $a, Contact $b): array
    {
        $ta = $a->createdAt?->getTimestamp() ?? PHP_INT_MAX;
        $tb = $b->createdAt?->getTimestamp() ?? PHP_INT_MAX;
        if ($ta === $tb) {
            return ($a->id ?? PHP_INT_MAX) <= ($b->id ?? PHP_INT_MAX) ? [$a, $b] : [$b, $a];
        }

        return $ta < $tb ? [$a, $b] : [$b, $a];
    }

    /**
     * May a device's current contact be folded into the contact a new proof points at? Only when the device's
     * contact carries no proof-level identity of its own (it is anonymous, or holds only claimed addresses).
     * Otherwise the device is someone else's (a shared computer): rebind it instead of merging two people.
     *
     * @param list<ContactIdentity> $deviceContactIdentities
     */
    public function mayFoldDeviceContact(array $deviceContactIdentities): bool
    {
        return $this->isOpen($deviceContactIdentities);
    }

    /**
     * Does a contact hold no proof of its own (0.5.5)? True when it has no account identity (a WordPress user, a
     * signed-in storefront customer, a shop) and no verified address: only typed addresses, if any. Its devices see only
     * the chats they started. A mailbox proof (code, link, DMARC) may join or verify such a record; a record with an
     * account or other proofs is never joined on a typed address, since whoever holds that account may not own the
     * mailbox (CORE-SPEC §7.2: a typed address never opens anything).
     *
     * @param list<ContactIdentity> $identities
     */
    public function isOpen(array $identities): bool
    {
        foreach ($identities as $identity) {
            if ($identity->isVerified() || $identity->kind !== IdentityKind::Email) {
                return false;
            }
        }

        return true;
    }

    /**
     * A claimed address that equals another contact's verified address: no merge, but operators see "possibly the
     * same person as …" with a Merge button.
     */
    public function isPossibleDuplicate(?ContactIdentity $existing, int $contactId): bool
    {
        return $existing !== null && $existing->contactId !== $contactId && $existing->isVerified();
    }
}
