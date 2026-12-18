<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use DateTimeImmutable;
use Silc\Vendor\Psr\Clock\ClockInterface;
use Silc\Vendor\Psr\Log\LoggerInterface;
use Silc\Vendor\Psr\Log\NullLogger;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ContactIdentity;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\DeviceBinding;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\IdentityKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Ids;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ProofKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Exception\DuplicateIdentity;
use Silc\Vendor\SalesIgniter\ConversationCore\Exception\NotAllowed;
use Silc\Vendor\SalesIgniter\ConversationCore\Exception\NotFound;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ContactStore;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ConversationStore;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\TransactionRunner;

/**
 * Contacts, devices and proofs (CORE-SPEC §7): who is who, and what a device has proven. Every lookup follows
 * merges to the surviving contact. Merges happen only on proof (MergeRules), and never upgrade a device's proof.
 */
final class Contacts
{
    private const MAX_MERGE_DEPTH = 20;

    /** Why two contacts merged (the merge listeners' third argument and the log's `reason`). */
    public const MERGE_OPERATOR = 'operator';

    /** A browser proved an address with a code: its own record joined the record holding that address. */
    public const MERGE_CODE = 'code';

    /** A visitor's anonymous record joined the account's record when they signed in. */
    public const MERGE_LOGIN = 'login';

    /** Two records that had both proven the same address (0.5.5: never on a typed address alone). */
    public const MERGE_SAME_EMAIL = 'same verified email';

    /** 0.5.5: someone signed in to an account on a browser that had proven the account's email with a code. */
    public const MERGE_SIGNED_IN = 'signed in with a proven email';

    /** @var list<callable(int, int, string): void> called inside the merge's transaction (0.5: Secure details follow) */
    private array $mergeListeners = [];

    public function __construct(
        private readonly ContactStore $store,
        private readonly TransactionRunner $tx,
        private readonly ClockInterface $clock,
        private readonly MergeRules $rules = new MergeRules(),
        private readonly bool $trustPlatformAccountEmails = false,
        private readonly LoggerInterface $logger = new NullLogger(),
        /** 0.5.5: tells a record made from emails from one a browser chatted on (null: every record counts as chatted on). */
        private readonly ?ConversationStore $conversations = null,
    ) {
    }

    /**
     * Called with (survivor id, merged id, reason) after two contacts merged, inside the merge's transaction (0.5: the
     * vault reseals the merged contact's Secure details for the survivor; 0.5.5: the reason, one of the `MERGE_*`
     * constants, so a platform can record automatic joins in the contact's history). A listener must not throw.
     *
     * @param callable(int, int, string): void $listener
     */
    public function addMergeListener(callable $listener): void
    {
        $this->mergeListeners[] = $listener;
    }

    // ---- lookups ---------------------------------------------------------------------------------------------

    /** The contact, following merges to the survivor. */
    public function find(int $id): ?Contact
    {
        $contact = $this->store->find($id);
        $depth = 0;
        while ($contact !== null && $contact->mergedIntoId !== null && $depth++ < self::MAX_MERGE_DEPTH) {
            $contact = $this->store->find($contact->mergedIntoId);
        }

        return $contact;
    }

    public function get(int $id): Contact
    {
        return $this->find($id) ?? throw NotFound::contact($id);
    }

    public function resolveId(int $id): int
    {
        $contact = $this->find($id);

        return $contact !== null && $contact->id !== null ? $contact->id : $id;
    }

    public function findByPublicId(string $publicId): ?Contact
    {
        $contact = $this->store->findByPublicId($publicId);

        return $contact?->id === null ? null : $this->find($contact->id);
    }

    public function findByVerifiedEmail(string $email): ?Contact
    {
        $email = EmailAddress::normalise($email);
        $identity = $email === null ? null : $this->store->findIdentity(IdentityKind::Email, $email);

        return $identity !== null && $identity->isVerified() ? $this->find($identity->contactId) : null;
    }

    /** Verified holder first, else whoever claimed the address. */
    public function findByEmail(string $email): ?Contact
    {
        $email = EmailAddress::normalise($email);
        $identity = $email === null ? null : $this->store->findIdentity(IdentityKind::Email, $email);

        return $identity === null ? null : $this->find($identity->contactId);
    }

    public function findByIdentity(IdentityKind $kind, string $value): ?Contact
    {
        $identity = $this->store->findIdentity($kind, $value);

        return $identity === null ? null : $this->find($identity->contactId);
    }

    /** @return list<ContactIdentity> */
    public function identities(int $contactId): array
    {
        return $this->store->identities($this->resolveId($contactId));
    }

    /**
     * Does the contact hold no proof of its own (no account, no verified address; `MergeRules::isOpen`, 0.5.5)? Its
     * devices see only the chats they started, so whatever is on the record was typed by them.
     */
    public function holdsNoProof(int $contactId): bool
    {
        return $this->rules->isOpen($this->identities($contactId));
    }

    /**
     * Is the record made only from mail (0.5.5)? It holds no proof of its own (`MergeRules::isOpen`) and no browser has
     * chatted on it: everything on it came from that address's mailbox, so a proof of the mailbox (the code, the link,
     * a DMARC pass) may verify or join it. A record a browser chatted on with only a typed address belongs to that
     * browser: only its own browser's proofs count for it.
     */
    public function mailOnly(int $contactId): bool
    {
        $contactId = $this->resolveId($contactId);
        if (! $this->rules->isOpen($this->store->identities($contactId))) {
            return false;
        }
        if ($this->conversations === null) {
            return false;
        }
        foreach ($this->conversations->forContact($contactId, 200) as $conversation) {
            if ($conversation->originDeviceId !== null) {
                return false;
            }
        }

        return true;
    }

    /** What the contact has proven about the address, for staff (0.5.5, "Same email as ... merge?"). */
    public function proofSummary(Contact $contact, string $email): ProofSummary
    {
        return ProofSummary::of($contact, $contact->id !== null ? $this->identities($contact->id) : [], $email);
    }

    // ---- creating ------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $data */
    public function create(?string $name = null, array $data = []): Contact
    {
        $now = $this->now();

        return $this->store->create(new Contact(
            id: null,
            publicId: Ids::ulid($now),
            name: $this->cleanName($name),
            data: $data,
            createdAt: $now,
            updatedAt: $now,
            lastSeenAt: $now,
        ));
    }

    /**
     * Finds the contact of an email sender (verified holder, else claimer) or creates one with a claimed identity.
     *
     * 0.5.5: the email lands on a claimer only when that record is made from mail too (`mailOnly`). A record a browser
     * chatted on, or one with an account (a WordPress user whose unconfirmed account email this is), only typed the
     * address: whoever typed it may not own the mailbox, so the sender's email never lands there. A new record takes
     * the typed address over (later emails from it land there too); staff see the two as the same email, and they join
     * once the other record proves the address (a code in its browser, or a code and a sign-in for an account).
     */
    public function findOrCreateByEmail(string $email, ?string $name = null): Contact
    {
        $normalised = EmailAddress::normalise($email) ?? throw new NotAllowed('Not an email address.');

        return $this->tx->run(function () use ($normalised, $name): Contact {
            $identity = $this->store->findIdentity(IdentityKind::Email, $normalised);
            $existing = $identity === null ? null : $this->find($identity->contactId);
            if ($existing !== null && ($identity?->isVerified() || ($this->mailOnly((int) $existing->id) && ! $existing->isBlocked()))) {
                return $existing;
            }
            $contact = $this->create($name);
            $contact = $this->store->update($contact->with(['primaryEmail' => $normalised]));
            if ($identity !== null && $existing !== null) {
                $this->store->updateIdentity($identity->with(['contactId' => $contact->id]));
                $this->logger->info('conversation-core: an email from an address typed on another record started a new record', [
                    'contact_id' => $contact->id,
                    'typed_on_contact_id' => $existing->id,
                ]);
            } else {
                $this->addIdentitySafely(new ContactIdentity(null, (int) $contact->id, IdentityKind::Email, $normalised, null, ProofKind::Claimed, $this->now()));
            }

            return $contact;
        });
    }

    // ---- devices -------------------------------------------------------------------------------------------

    /** Opens the device of a cookie token, or creates a new device (and token) when the token is missing or unknown. */
    public function openDevice(?string $rawToken): DeviceSession
    {
        $now = $this->now();
        if ($rawToken !== null && preg_match('/^[a-f0-9]{32}$/', $rawToken) === 1) {
            $device = $this->store->findDeviceByTokenHash(Ids::tokenHash($rawToken));
            if ($device !== null) {
                return new DeviceSession($this->store->updateDevice($device->with(['lastSeenAt' => $now])), null, false);
            }
        }
        $token = Ids::deviceToken();
        $device = $this->store->createDevice(new Device(null, Ids::tokenHash($token), null, $now, $now));

        return new DeviceSession($device, $token, true);
    }

    public function findDeviceByToken(string $rawToken): ?Device
    {
        if (preg_match('/^[a-f0-9]{32}$/', $rawToken) !== 1) {
            return null;
        }

        return $this->store->findDeviceByTokenHash(Ids::tokenHash($rawToken));
    }

    public function touchDevice(Device $device, ?DateTimeImmutable $at = null): Device
    {
        return $this->store->updateDevice($device->with(['lastSeenAt' => $at ?? $this->now()]));
    }

    /** The device's contact, creating an anonymous one (and linking it) when the device has none yet. */
    public function contactForDevice(Device $device, ?string $name = null): Contact
    {
        if ($device->contactId !== null) {
            $contact = $this->find($device->contactId);
            if ($contact !== null) {
                if ($name !== null && $contact->name === null) {
                    $contact = $this->store->update($contact->with(['name' => $this->cleanName($name), 'updatedAt' => $this->now()]));
                }

                return $contact;
            }
        }

        return $this->tx->run(function () use ($device, $name): Contact {
            $contact = $this->create($name);
            $this->store->updateDevice($device->with(['contactId' => $contact->id]));

            return $contact;
        });
    }

    // ---- claims and proofs -----------------------------------------------------------------------------------

    /**
     * A visitor typed an address (pre-chat or later). It becomes the contact's delivery address unless the contact
     * already has a verified one, and a claimed identity when nobody holds the address yet. It opens nothing.
     */
    public function claimEmail(Contact $contact, string $email, ?string $name = null): ClaimResult
    {
        $normalised = EmailAddress::normalise($email) ?? throw new NotAllowed('Not an email address.');
        $contactId = $contact->id ?? throw new \LogicException('Contact not stored.');

        return $this->tx->run(function () use ($contact, $contactId, $normalised, $name): ClaimResult {
            $existing = $this->store->findIdentity(IdentityKind::Email, $normalised);
            if ($existing === null) {
                $this->addIdentitySafely(new ContactIdentity(null, $contactId, IdentityKind::Email, $normalised, null, ProofKind::Claimed, $this->now()));
            }
            $changes = ['updatedAt' => $this->now()];
            if (! $contact->hasVerifiedEmail() || $contact->primaryEmail === $normalised) {
                $changes['primaryEmail'] = $normalised;
                $changes['emailVerifiedAt'] = $contact->primaryEmail === $normalised ? $contact->emailVerifiedAt : null;
            }
            if ($name !== null && $contact->name === null) {
                $changes['name'] = $this->cleanName($name);
            }
            $contact = $this->store->update($contact->with($changes));
            $duplicate = null;
            if ($existing !== null && $this->rules->isPossibleDuplicate($existing, $contactId)) {
                $other = $this->find($existing->contactId);
                $duplicate = $other !== null && $other->id !== $contactId ? $other : null;
            }

            return new ClaimResult($contact, $duplicate);
        });
    }

    /** Applies a device-binding proof (login, code, link, shopify). */
    public function prove(Device $device, Proof $proof): ProofResult
    {
        if (! $proof->bindsDevice()) {
            throw new \InvalidArgumentException('A ' . $proof->kind->value . ' proof does not bind a device.');
        }
        if ($device->id === null) {
            throw new \LogicException('Device not stored.');
        }
        // the caller's copy may be stale (contactForDevice() links the stored device, not the caller's object)
        $device = $this->store->findDevice($device->id) ?? throw NotFound::device($device->id);

        return $this->tx->run(fn (): ProofResult => match ($proof->kind) {
            ProofKind::Login, ProofKind::Shopify => $this->proveAccount($device, $proof),
            ProofKind::Code => $this->proveCode($device, $proof),
            ProofKind::Link => $this->proveLink($device, $proof),
            default => throw new \InvalidArgumentException('Unsupported proof'),
        });
    }

    /**
     * Marks an address verified for a contact (code, link, dmarc, or a trusted platform account email). When another
     * contact holds the same address verified, the two merge (the older survives); when another contact only
     * claimed it, the identity moves here. Returns the (surviving) contact.
     *
     * The caller decides that the proof is this contact's own (0.5.5: `prove()` and `verifyFromEmail()` never call it
     * for a record whose typed address someone else proved). A blocked record is never joined: the address stays with
     * its holder and the contact is returned unchanged (staff see the two as the same email).
     */
    public function verifyEmail(Contact $contact, string $email, ProofKind $proof): Contact
    {
        $normalised = EmailAddress::normalise($email) ?? throw new NotAllowed('Not an email address.');

        return $this->tx->run(function () use ($contact, $normalised, $proof): Contact {
            $contact = $this->get((int) $contact->id);
            $now = $this->now();
            $identity = $this->store->findIdentity(IdentityKind::Email, $normalised);
            if ($identity !== null && $this->resolveId($identity->contactId) !== $contact->id) {
                $holder = $this->get($identity->contactId);
                if ($identity->isVerified()) {
                    if ($holder->isBlocked() || $contact->isBlocked()) {
                        $this->logger->info('conversation-core: same verified email, not joined (a record is blocked)', [
                            'contact_id' => $contact->id,
                            'holder_id' => $holder->id,
                        ]);

                        return $contact;
                    }
                    [$survivor, $merged] = $this->rules->survivor($contact, $holder);
                    $contact = $this->mergeInto((int) $survivor->id, (int) $merged->id, self::MERGE_SAME_EMAIL);
                    $identity = $this->store->findIdentity(IdentityKind::Email, $normalised);
                } else {
                    $identity = $this->store->updateIdentity($identity->with(['contactId' => $contact->id]));
                }
            }
            if ($identity === null) {
                $this->addIdentitySafely(new ContactIdentity(null, (int) $contact->id, IdentityKind::Email, $normalised, $now, $proof, $now));
            } elseif (! $identity->isVerified()) {
                $this->store->updateIdentity($identity->with(['verifiedAt' => $now, 'proof' => $proof]));
            }
            $contact = $this->get((int) $contact->id);
            if ($contact->primaryEmail === null || ! $contact->hasVerifiedEmail() || $contact->primaryEmail === $normalised) {
                $contact = $this->store->update($contact->with([
                    'primaryEmail' => $normalised,
                    'emailVerifiedAt' => $contact->primaryEmail === $normalised && $contact->emailVerifiedAt !== null ? $contact->emailVerifiedAt : $now,
                    'updatedAt' => $now,
                ]));
            }

            return $contact;
        });
    }

    /**
     * A DMARC-passed email from `$email` that landed on `$contact` (0.5.5). It proves the sender owns the mailbox, but
     * nothing ties it to whoever typed that address into a chat, so it verifies the address only on a record made from
     * mail (`mailOnly`) and only when no other record has proven the address: an email never joins two records and
     * never verifies a chat's typed address (staff see them as the same email). Returns the contact, verified or as it
     * was.
     */
    public function verifyFromEmail(Contact $contact, string $email): Contact
    {
        $normalised = EmailAddress::normalise($email);
        if ($normalised === null || $contact->id === null) {
            return $contact;
        }

        return $this->tx->run(function () use ($contact, $normalised): Contact {
            $contact = $this->get((int) $contact->id);
            $identity = $this->store->findIdentity(IdentityKind::Email, $normalised);
            $mine = $identity !== null && $this->resolveId($identity->contactId) === $contact->id;
            if ($mine && $identity->isVerified()) {
                return $contact;
            }
            if ($contact->isBlocked() || ! $this->mailOnly((int) $contact->id) || $this->provenElsewhere($normalised, (int) $contact->id)) {
                return $contact;
            }

            return $this->verifyEmail($contact, $normalised, ProofKind::Dmarc);
        });
    }

    /** An operator (or a proof) merges two contacts. Audited by the platform through the logger context. */
    public function merge(int $survivorId, int $mergedId, string $reason = self::MERGE_OPERATOR): Contact
    {
        return $this->tx->run(fn (): Contact => $this->mergeInto($this->resolveId($survivorId), $this->resolveId($mergedId), $reason));
    }

    /** Blocks a contact: every device binding goes (link grants and logins), so only devices that started a chat keep it. */
    public function block(Contact $contact): Contact
    {
        $id = (int) $contact->id;

        return $this->tx->run(function () use ($contact, $id): Contact {
            $this->store->removeBindingsForContact($id);

            return $this->store->update($contact->with(['blockedAt' => $this->now(), 'updatedAt' => $this->now()]));
        });
    }

    public function unblock(Contact $contact): Contact
    {
        return $this->store->update($contact->with(['blockedAt' => null, 'updatedAt' => $this->now()]));
    }

    // ---- internals -----------------------------------------------------------------------------------------

    private function proveAccount(Device $device, Proof $proof): ProofResult
    {
        $kind = $proof->identityKind ?? IdentityKind::External;
        $value = (string) $proof->identityValue;
        $now = $this->now();
        $deviceContact = $device->contactId !== null ? $this->find($device->contactId) : null;
        $foldable = $deviceContact !== null && $this->rules->mayFoldDeviceContact($this->store->identities((int) $deviceContact->id));

        $userContact = $this->findByIdentity($kind, $value);
        if ($userContact === null) {
            $userContact = $foldable && $deviceContact !== null ? $deviceContact : $this->create($proof->name);
            $this->addIdentitySafely(new ContactIdentity(null, (int) $userContact->id, $kind, $value, $now, $proof->kind, $now));
        }

        $merged = null;
        if ($foldable && $deviceContact !== null && $deviceContact->id !== $userContact->id) {
            // CORE-SPEC §7.2 rule 3: the visitor's contact merges into the user's contact.
            $userContact = $this->mergeInto((int) $userContact->id, (int) $deviceContact->id, self::MERGE_LOGIN);
            $merged = $deviceContact->id;
        }
        if ($proof->name !== null && $userContact->name === null) {
            $userContact = $this->store->update($userContact->with(['name' => $this->cleanName($proof->name), 'updatedAt' => $now]));
        }

        $offer = null;
        if ($proof->email !== null) {
            if ($this->trustPlatformAccountEmails || ($proof->emailConfirmed && ! $this->heldByAnotherAccount($proof->email, (int) $userContact->id))) {
                // a confirmed account email is proven here; it joins a record that proved it too, but never another
                // account (two staff of one store, or one person on two stores, stay two contacts)
                $userContact = $this->verifyEmail($userContact, $proof->email, $proof->kind);
            } else {
                $existing = $this->store->findIdentity(IdentityKind::Email, $proof->email);
                if ($existing === null) {
                    $this->addIdentitySafely(new ContactIdentity(null, (int) $userContact->id, IdentityKind::Email, $proof->email, null, ProofKind::Claimed, $now));
                } elseif ($this->resolveId($existing->contactId) !== $userContact->id) {
                    $offer = $proof->email;
                }
                if ($userContact->primaryEmail === null) {
                    $userContact = $this->store->update($userContact->with(['primaryEmail' => $proof->email, 'updatedAt' => $now]));
                }
                $joined = $this->joinSignedIn($device, $userContact, $proof->email);
                if ($joined !== null) {
                    [$userContact, $merged] = $joined;
                    $offer = null;
                }
            }
        }

        $device = $this->bind($device, (int) $userContact->id, $proof->kind, null);

        return new ProofResult($userContact, $device, $merged, $offer);
    }

    /**
     * 0.5.5: someone signs in to an account whose email this same browser proved with a code (it holds a code binding to
     * the record that holds the address verified). The person at the keyboard has proven both, so the account's record
     * and that record join (the older survives). Only for the account's own email: on a shared computer, another
     * person's proven address never joins the account. Never with a blocked record.
     *
     * @return array{0: Contact, 1: int}|null [survivor, merged id]
     */
    private function joinSignedIn(Device $device, Contact $userContact, string $accountEmail): ?array
    {
        $identity = $this->store->findIdentity(IdentityKind::Email, $accountEmail);
        if ($identity === null || ! $identity->isVerified()) {
            return null;
        }
        $holder = $this->find($identity->contactId);
        if ($holder === null || $holder->id === $userContact->id || $holder->isBlocked() || $userContact->isBlocked()) {
            return null;
        }
        if (! $this->deviceHolds($device, (int) $holder->id, ProofKind::Code)) {
            return null;
        }
        [$survivor, $old] = $this->rules->survivor($userContact, $holder);

        return [$this->mergeInto((int) $survivor->id, (int) $old->id, self::MERGE_SIGNED_IN), (int) $old->id];
    }

    /** Whether the device holds an active, contact-wide binding of this proof to the contact (after merges). */
    private function deviceHolds(Device $device, int $contactId, ProofKind $proof): bool
    {
        $now = $this->now();
        foreach ($this->store->bindingsForDevice((int) $device->id) as $binding) {
            if ($binding->proof === $proof && $binding->coversContact() && $binding->isActive($now) && $this->resolveId($binding->contactId) === $contactId) {
                return true;
            }
        }

        return false;
    }

    /** Whether another contact holds this address verified and has an account of its own (0.5.5). */
    private function heldByAnotherAccount(string $email, int $contactId): bool
    {
        $identity = $this->store->findIdentity(IdentityKind::Email, $email);
        if ($identity === null || ! $identity->isVerified() || $this->resolveId($identity->contactId) === $contactId) {
            return false;
        }
        foreach ($this->store->identities($this->resolveId($identity->contactId)) as $other) {
            if ($other->kind !== IdentityKind::Email) {
                return true;
            }
        }

        return false;
    }

    /** Whether another (surviving) contact holds this address verified. */
    private function provenElsewhere(string $email, int $contactId): bool
    {
        $identity = $this->store->findIdentity(IdentityKind::Email, $email);

        return $identity !== null && $identity->isVerified() && $this->resolveId($identity->contactId) !== $contactId;
    }

    /**
     * The device typed the code emailed to the address: it controls that mailbox. It joins the record holding the
     * address when that record proved it too, or is made from mail (`mailOnly`: emails from the address, no browser).
     * A record that only typed the address (a chat in another browser, an account whose email nobody confirmed) is never
     * joined (0.5.5, CORE-SPEC §7.2): whoever typed it may not own the mailbox, and joining would put their browser on
     * this person's record. The prover's own record takes the address then, the prover may see the other record's chats
     * (`grantTyped`), `sameEmailContactId` names that record and staff decide; the two join on their own once the other
     * record proves the address too.
     */
    private function proveCode(Device $device, Proof $proof): ProofResult
    {
        $email = (string) $proof->email;
        $deviceContact = $device->contactId !== null ? $this->find($device->contactId) : null;
        $foldable = $deviceContact !== null && $this->rules->mayFoldDeviceContact($this->store->identities((int) $deviceContact->id));

        $identity = $this->store->findIdentity(IdentityKind::Email, $email);
        $target = $identity === null ? null : $this->find($identity->contactId);
        $sameEmail = null;
        if ($target !== null && ! $identity?->isVerified()) {
            $own = $deviceContact !== null && $target->id === $deviceContact->id;
            if ($own ? ! $foldable : ($target->isBlocked() || ! $this->mailOnly((int) $target->id))) {
                // typed on another record (or on this browser's account): not joined
                $sameEmail = $own ? null : $target->id;
                $target = null;
            }
        }
        if ($target === null) {
            $target = $foldable && $deviceContact !== null ? $deviceContact : $this->create();
        }
        $merged = null;
        if ($foldable && $deviceContact !== null && $deviceContact->id !== $target->id) {
            [$survivor, $old] = $this->rules->survivor($target, $deviceContact);
            $target = $this->mergeInto((int) $survivor->id, (int) $old->id, self::MERGE_CODE);
            $merged = $old->id;
        }
        $target = $this->verifyEmail($target, $email, ProofKind::Code);
        $device = $this->bind($device, (int) $target->id, ProofKind::Code, null);
        if ($sameEmail !== null) {
            $this->grantTyped($device, $sameEmail);
        }

        return new ProofResult($target, $device, $merged, null, $sameEmail);
    }

    /**
     * The prover may see the chats of the record that typed its address (0.5.5), one by one, as if it had opened each
     * chat's Continue link: they were written under that address, so their emails went to the mailbox it just proved.
     * The records stay apart (staff decide), and the typer's browsers gain nothing. Never for a blocked record.
     */
    private function grantTyped(Device $device, int $typedOn): void
    {
        $typed = $this->find($typedOn);
        if ($typed === null || $typed->id === null || $typed->isBlocked() || $this->conversations === null) {
            return;
        }
        foreach ($this->conversations->forContact($typed->id, 50) as $conversation) {
            if ($conversation->id !== null) {
                $this->bind($device, $typed->id, ProofKind::Link, $conversation->id, false);
            }
        }
    }

    /**
     * The device opened a Continue-in-chat link: it may see that one conversation. The link was emailed to the
     * contact's address, so it proves the mailbox, not the person who typed the address into a chat. It verifies the
     * address on the contact (0.5.5) only when the contact holds no proof of its own and either the link is opened in
     * the contact's own browser or the contact is made from mail (`mailOnly`). Verifying joins the contact to another
     * record that proved the address (both proved it). Opened in another browser, a chat's link opens that chat and
     * nothing else: it never makes a typed address proven, so it never joins a typer to the customer's record.
     */
    private function proveLink(Device $device, Proof $proof): ProofResult
    {
        $target = $this->get((int) $proof->contactId);
        if ($target->isBlocked()) {
            throw new NotAllowed('This link no longer works.');
        }
        if ($target->primaryEmail !== null && $target->emailVerifiedAt === null && $this->rules->isOpen($this->store->identities((int) $target->id))) {
            $own = $device->contactId !== null && $this->resolveId($device->contactId) === $target->id;
            if ($own || $this->mailOnly((int) $target->id)) {
                $target = $this->verifyEmail($target, $target->primaryEmail, ProofKind::Link);
            }
        }
        // a browser with no record of its own takes the contact's only when the address is proven there: a chat's link
        // opened elsewhere leaves the browser off the typer's record (its own chats start a record of their own)
        $device = $this->bind($device, (int) $target->id, ProofKind::Link, $proof->conversationId, $device->contactId === null && $target->emailVerifiedAt !== null);

        return new ProofResult($target, $device);
    }

    private function bind(Device $device, int $contactId, ProofKind $proof, ?int $conversationId, bool $adopt = true): Device
    {
        $now = $this->now();
        $exists = false;
        foreach ($this->store->bindingsForDevice((int) $device->id) as $binding) {
            if ($binding->isActive($now) && $this->resolveId($binding->contactId) === $contactId
                && $binding->proof === $proof && $binding->conversationId === $conversationId) {
                $exists = true;
                break;
            }
        }
        if (! $exists) {
            $this->store->addBinding(new DeviceBinding(null, (int) $device->id, $contactId, $proof, $conversationId, $now));
        }
        $fresh = $this->store->findDevice((int) $device->id) ?? $device;
        if ($adopt && $fresh->contactId !== $contactId) {
            $fresh = $this->store->updateDevice($fresh->with(['contactId' => $contactId, 'lastSeenAt' => $now]));
        }

        return $fresh;
    }

    private function mergeInto(int $survivorId, int $mergedId, string $reason): Contact
    {
        if ($survivorId === $mergedId) {
            return $this->get($survivorId);
        }
        $survivor = $this->get($survivorId);
        $merged = $this->get($mergedId);
        $this->store->merge($survivorId, $mergedId);
        foreach ($this->mergeListeners as $listener) {
            try {
                $listener($survivorId, $mergedId, $reason);
            } catch (\Throwable $e) {
                $this->logger->error('conversation-core: a merge listener failed', ['error' => $e->getMessage()]);
            }
        }
        $changes = [];
        if ($survivor->name === null && $merged->name !== null) {
            $changes['name'] = $merged->name;
        }
        if ($survivor->primaryEmail === null && $merged->primaryEmail !== null) {
            $changes['primaryEmail'] = $merged->primaryEmail;
            $changes['emailVerifiedAt'] = $merged->emailVerifiedAt;
        } elseif (! $survivor->hasVerifiedEmail() && $merged->hasVerifiedEmail()) {
            $changes['primaryEmail'] = $merged->primaryEmail;
            $changes['emailVerifiedAt'] = $merged->emailVerifiedAt;
        }
        if ($changes !== []) {
            $changes['updatedAt'] = $this->now();
            $survivor = $this->store->update($this->get($survivorId)->with($changes));
        }
        $this->logger->info('conversation-core: contacts merged', [
            'survivor_id' => $survivorId,
            'merged_id' => $mergedId,
            'reason' => $reason,
        ]);

        return $this->get($survivorId);
    }

    private function addIdentitySafely(ContactIdentity $identity): ?ContactIdentity
    {
        try {
            return $this->store->addIdentity($identity);
        } catch (DuplicateIdentity) {
            return null;
        }
    }

    private function cleanName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }
        $name = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name) ?? '');

        return $name === '' ? null : mb_substr($name, 0, 120);
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }
}
