<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ContactIdentity;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\IdentityKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ProofKind;

/**
 * What one contact has proven about an address, as data a platform puts into plain words for staff (0.5.5: "Same
 * email as ... merge?"): how the address was proven on this record (`proof`: code, link, dmarc, login, shopify), or
 * that it was only typed (`typed`), plus the accounts the record holds (a WordPress user, a signed-in storefront
 * customer) and whether it is blocked.
 */
final class ProofSummary
{
    /** @param list<string> $accounts identity kinds other than email (`IdentityKind` values) */
    public function __construct(
        public readonly string $email,
        public readonly ?ProofKind $proof,
        public readonly bool $typed,
        public readonly array $accounts,
        public readonly bool $blocked,
    ) {
    }

    /** @param list<ContactIdentity> $identities the contact's identities (after merges) */
    public static function of(Contact $contact, array $identities, string $email): self
    {
        $email = EmailAddress::normalise($email) ?? strtolower(trim($email));
        $proof = null;
        $typed = false;
        $accounts = [];
        foreach ($identities as $identity) {
            if ($identity->kind === IdentityKind::Email) {
                if ($identity->value === $email) {
                    if ($identity->isVerified()) {
                        $proof = $identity->proof ?? ProofKind::Code;
                    } else {
                        $typed = true;
                    }
                }
                continue;
            }
            $accounts[] = $identity->kind->value;
        }
        if ($proof === null && $contact->primaryEmail === $email) {
            $typed = true;
        }

        return new self($email, $proof, $proof === null && $typed, array_values(array_unique($accounts)), $contact->isBlocked());
    }

    /** @return array{email: string, proof: string|null, typed: bool, accounts: list<string>, blocked: bool} */
    public function toArray(): array
    {
        return [
            'email' => $this->email,
            'proof' => $this->proof?->value,
            'typed' => $this->typed,
            'accounts' => $this->accounts,
            'blocked' => $this->blocked,
        ];
    }
}
