<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ContactIdentity;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\DeviceBinding;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\IdentityKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Exception\DuplicateIdentity;

/**
 * Contacts, their identities, devices and device bindings (CORE-SPEC §3, §4.1). Lookups return raw rows; the core's
 * `Identity\Contacts` follows `merged_into_id` to the survivor. Contract: `Testing\Contract\ContactStoreContract`.
 */
interface ContactStore
{
    public function create(Contact $contact): Contact;

    public function find(int $id): ?Contact;

    public function findByPublicId(string $publicId): ?Contact;

    public function update(Contact $contact): Contact;

    /** The identity with this kind and (already normalised) value, whichever contact holds it. */
    public function findIdentity(IdentityKind $kind, string $value): ?ContactIdentity;

    /** @throws DuplicateIdentity when (kind, value) already exists */
    public function addIdentity(ContactIdentity $identity): ContactIdentity;

    public function updateIdentity(ContactIdentity $identity): ContactIdentity;

    /** @return list<ContactIdentity> */
    public function identities(int $contactId): array;

    /**
     * Moves everything from the merged contact to the survivor in one transaction: conversations (`contact_id`),
     * identities (a duplicate kind+value of the survivor's is dropped, keeping the verified one), device bindings
     * and devices. Sets the merged contact's `merged_into_id`. Never changes a binding's proof.
     */
    public function merge(int $survivorId, int $mergedId): void;

    public function createDevice(Device $device): Device;

    public function findDevice(int $id): ?Device;

    public function findDeviceByTokenHash(string $tokenHash): ?Device;

    public function updateDevice(Device $device): Device;

    public function addBinding(DeviceBinding $binding): DeviceBinding;

    /** @return list<DeviceBinding> bindings of one device (expired ones included; the core checks) */
    public function bindingsForDevice(int $deviceId): array;

    /** @return list<DeviceBinding> bindings to one contact (expired ones included) */
    public function bindingsForContact(int $contactId): array;

    /** Removes every binding to a contact (the contact was blocked or deleted). */
    public function removeBindingsForContact(int $contactId): void;
}
