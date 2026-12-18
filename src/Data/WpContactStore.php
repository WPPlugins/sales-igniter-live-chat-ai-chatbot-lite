<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

use DateTimeImmutable;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ContactIdentity;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\DeviceBinding;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\IdentityKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ProofKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Exception\DuplicateIdentity;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ContactStore;

/**
 * The core's ContactStore on `silc_contacts`, `silc_contact_identities`, `silc_visitors` (the core's devices) and
 * `silc_device_bindings`. The WordPress-only contact columns (phone, company, segments…) are left alone.
 */
final class WpContactStore implements ContactStore
{
    public function __construct(private readonly Db $db)
    {
    }

    public function create(Contact $contact): Contact
    {
        $now = Db::dt(new DateTimeImmutable('now'));
        $id = $this->db->insert('contacts', $this->columns($contact) + ['first_seen_at' => Db::dt($contact->createdAt) ?? $now]);

        return $contact->with(['id' => $id]);
    }

    public function find(int $id): ?Contact
    {
        $row = $this->db->row('SELECT * FROM ' . $this->db->table('contacts') . ' WHERE id = %d', $id);

        return $row === null ? null : self::hydrate($row);
    }

    public function findByPublicId(string $publicId): ?Contact
    {
        $row = $this->db->row('SELECT * FROM ' . $this->db->table('contacts') . ' WHERE public_id = %s', $publicId);

        return $row === null ? null : self::hydrate($row);
    }

    public function update(Contact $contact): Contact
    {
        $this->db->update('contacts', $this->columns($contact), ['id' => (int) $contact->id]);

        return $contact;
    }

    public function findIdentity(IdentityKind $kind, string $value): ?ContactIdentity
    {
        $row = $this->db->row(
            'SELECT * FROM ' . $this->db->table('contact_identities') . ' WHERE kind = %s AND value = %s',
            $kind->value,
            $value
        );

        return $row === null ? null : self::hydrateIdentity($row);
    }

    public function addIdentity(ContactIdentity $identity): ContactIdentity
    {
        if ($this->findIdentity($identity->kind, $identity->value) !== null) {
            throw new DuplicateIdentity(sprintf('The %s identity is already taken.', $identity->kind->value)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed as HTML
        }
        $id = $this->db->insertUnique('contact_identities', [
            'contact_id' => $identity->contactId,
            'kind' => $identity->kind->value,
            'value' => $identity->value,
            'verified_at' => Db::dt($identity->verifiedAt),
            'proof' => $identity->proof?->value,
            'created_at' => Db::dt($identity->createdAt ?? new DateTimeImmutable('now')),
        ]);
        if ($id === null) {
            throw new DuplicateIdentity(sprintf('The %s identity is already taken.', $identity->kind->value)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed as HTML
        }

        return $identity->with(['id' => $id]);
    }

    public function updateIdentity(ContactIdentity $identity): ContactIdentity
    {
        $this->db->update('contact_identities', [
            'contact_id' => $identity->contactId,
            'verified_at' => Db::dt($identity->verifiedAt),
            'proof' => $identity->proof?->value,
        ], ['id' => (int) $identity->id]);

        return $identity;
    }

    public function identities(int $contactId): array
    {
        $rows = $this->db->rows('SELECT * FROM ' . $this->db->table('contact_identities') . ' WHERE contact_id = %d ORDER BY id', $contactId);

        return array_map([self::class, 'hydrateIdentity'], $rows);
    }

    public function merge(int $survivorId, int $mergedId): void
    {
        if ($survivorId === $mergedId) {
            return;
        }
        $this->db->transaction(function () use ($survivorId, $mergedId): void {
            $now = Db::dt(new DateTimeImmutable('now'));
            $this->db->query('UPDATE ' . $this->db->table('conversations') . ' SET contact_id = %d WHERE contact_id = %d', $survivorId, $mergedId);
            // (kind, value) is unique across contacts, so the merged contact's identities can simply move
            $this->db->query('UPDATE ' . $this->db->table('contact_identities') . ' SET contact_id = %d WHERE contact_id = %d', $survivorId, $mergedId);
            $this->db->query('UPDATE ' . $this->db->table('device_bindings') . ' SET contact_id = %d WHERE contact_id = %d', $survivorId, $mergedId);
            $this->db->query('UPDATE ' . $this->db->table('visitors') . ' SET contact_id = %d WHERE contact_id = %d', $survivorId, $mergedId);
            // contacts merged into the merged one earlier now point at the survivor directly
            $this->db->query('UPDATE ' . $this->db->table('contacts') . ' SET merged_into_id = %d WHERE merged_into_id = %d', $survivorId, $mergedId);
            $this->db->query('UPDATE ' . $this->db->table('contacts') . ' SET merged_into_id = %d, updated_at = %s WHERE id = %d', $survivorId, $now, $mergedId);
            do_action('silc_contacts_merged', $survivorId, $mergedId);
        });
    }

    public function createDevice(Device $device): Device
    {
        $id = $this->db->insert('visitors', [
            'token_hash' => $device->tokenHash,
            'contact_id' => $device->contactId,
            'first_seen_at' => Db::dt($device->firstSeenAt),
            'last_seen_at' => Db::dt($device->lastSeenAt),
            // Live visitors lists a device by its last check-in (`Tracker`): a new device is on the site now (in app
            // mode only once it has a chat, D6: the Tracker's and the event poll's check-ins set it then)
            'checked_at' => apply_filters('silc_device_checks_in', true) ? Db::dt($device->lastSeenAt) : null,
            // the website the browser is on
            'site_id' => \SalesIgniter\LiveChat\Plugin::siteId(),
        ]);

        return $device->with(['id' => $id]);
    }

    public function findDevice(int $id): ?Device
    {
        $row = $this->db->row('SELECT id, token_hash, contact_id, first_seen_at, last_seen_at FROM ' . $this->db->table('visitors') . ' WHERE id = %d', $id);

        return $row === null ? null : self::hydrateDevice($row);
    }

    public function findDeviceByTokenHash(string $tokenHash): ?Device
    {
        $row = $this->db->row('SELECT id, token_hash, contact_id, first_seen_at, last_seen_at FROM ' . $this->db->table('visitors') . ' WHERE token_hash = %s', $tokenHash);

        return $row === null ? null : self::hydrateDevice($row);
    }

    public function updateDevice(Device $device): Device
    {
        $seen = Db::dt($device->lastSeenAt);
        $this->db->update('visitors', [
            'contact_id' => $device->contactId,
            'last_seen_at' => $seen,
        ], ['id' => (int) $device->id]);
        // Live visitors lists a device by its last check-in (`Tracker`); never moved back by an older copy. App mode
        // leaves it to the check-ins, which need a chat (D6).
        if (! apply_filters('silc_device_checks_in', true)) {
            return $device;
        }
        $this->db->query(
            'UPDATE ' . $this->db->table('visitors') . ' SET checked_at = %s, left_at = NULL WHERE id = %d AND (checked_at IS NULL OR checked_at < %s)',
            $seen,
            (int) $device->id,
            $seen
        );

        return $device;
    }

    public function addBinding(DeviceBinding $binding): DeviceBinding
    {
        $id = $this->db->insert('device_bindings', [
            'device_id' => $binding->deviceId,
            'contact_id' => $binding->contactId,
            'proof' => $binding->proof->value,
            'conversation_id' => $binding->conversationId,
            'created_at' => Db::dt($binding->createdAt ?? new DateTimeImmutable('now')),
            'expires_at' => Db::dt($binding->expiresAt),
        ]);

        return $binding->with(['id' => $id]);
    }

    public function bindingsForDevice(int $deviceId): array
    {
        $rows = $this->db->rows('SELECT * FROM ' . $this->db->table('device_bindings') . ' WHERE device_id = %d ORDER BY id', $deviceId);

        return array_map([self::class, 'hydrateBinding'], $rows);
    }

    public function bindingsForContact(int $contactId): array
    {
        $rows = $this->db->rows('SELECT * FROM ' . $this->db->table('device_bindings') . ' WHERE contact_id = %d ORDER BY id', $contactId);

        return array_map([self::class, 'hydrateBinding'], $rows);
    }

    public function removeBindingsForContact(int $contactId): void
    {
        $this->db->delete('device_bindings', ['contact_id' => $contactId]);
    }

    // ---- rows ------------------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $row */
    public static function hydrate(array $row): Contact
    {
        return new Contact(
            id: (int) $row['id'],
            publicId: (string) $row['public_id'],
            name: $row['name'] !== null ? (string) $row['name'] : null,
            primaryEmail: $row['primary_email'] !== null ? (string) $row['primary_email'] : null,
            emailVerifiedAt: Db::date($row['email_verified_at']),
            locale: $row['locale'] !== null ? (string) $row['locale'] : null,
            timezone: $row['timezone'] !== null ? (string) $row['timezone'] : null,
            mergedIntoId: Db::intOrNull($row['merged_into_id']),
            blockedAt: Db::date($row['blocked_at']),
            data: Db::fromJson($row['data']),
            createdAt: Db::date($row['created_at']),
            updatedAt: Db::date($row['updated_at']),
            lastSeenAt: Db::date($row['last_seen_at']),
        );
    }

    /** @param array<string, mixed> $row */
    public static function hydrateIdentity(array $row): ContactIdentity
    {
        return new ContactIdentity(
            id: (int) $row['id'],
            contactId: (int) $row['contact_id'],
            kind: IdentityKind::from((string) $row['kind']),
            value: (string) $row['value'],
            verifiedAt: Db::date($row['verified_at']),
            proof: $row['proof'] !== null && $row['proof'] !== '' ? ProofKind::from((string) $row['proof']) : null,
            createdAt: Db::date($row['created_at']),
        );
    }

    /** @param array<string, mixed> $row */
    public static function hydrateDevice(array $row): Device
    {
        return new Device(
            id: (int) $row['id'],
            tokenHash: (string) $row['token_hash'],
            contactId: Db::intOrNull($row['contact_id']),
            firstSeenAt: Db::date($row['first_seen_at']) ?? new DateTimeImmutable('now'),
            lastSeenAt: Db::date($row['last_seen_at']) ?? new DateTimeImmutable('now'),
        );
    }

    /** @param array<string, mixed> $row */
    public static function hydrateBinding(array $row): DeviceBinding
    {
        return new DeviceBinding(
            id: (int) $row['id'],
            deviceId: (int) $row['device_id'],
            contactId: (int) $row['contact_id'],
            proof: ProofKind::from((string) $row['proof']),
            conversationId: Db::intOrNull($row['conversation_id']),
            createdAt: Db::date($row['created_at']),
            expiresAt: Db::date($row['expires_at']),
        );
    }

    /** @return array<string, mixed> */
    private function columns(Contact $c): array
    {
        return [
            'public_id' => $c->publicId,
            'name' => $c->name,
            'primary_email' => $c->primaryEmail,
            'email_verified_at' => Db::dt($c->emailVerifiedAt),
            'locale' => $c->locale,
            'timezone' => $c->timezone,
            'merged_into_id' => $c->mergedIntoId,
            'blocked_at' => Db::dt($c->blockedAt),
            'data' => Db::json($c->data),
            'created_at' => Db::dt($c->createdAt ?? new DateTimeImmutable('now')),
            'updated_at' => Db::dt($c->updatedAt),
            'last_seen_at' => Db::dt($c->lastSeenAt),
        ];
    }
}
