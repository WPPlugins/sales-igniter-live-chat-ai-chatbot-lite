<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use Silc\Vendor\Psr\Clock\ClockInterface;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ContactStore;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ConversationStore;

/**
 * May this device see this conversation? (CORE-SPEC §7.3) True if the device started it, has a login / code /
 * shopify binding to the conversation's contact (after merges), or holds a link grant for this conversation.
 * A device that only typed an address sees only what it started.
 */
final class AccessPolicy
{
    public function __construct(
        private readonly ContactStore $store,
        private readonly Contacts $contacts,
        private readonly ClockInterface $clock,
    ) {
    }

    public function canSee(Device $device, Conversation $conversation): bool
    {
        if ($device->id === null) {
            return false;
        }
        if ($conversation->originDeviceId !== null && $conversation->originDeviceId === $device->id) {
            return true;
        }
        $now = $this->clock->now();
        $contactId = $conversation->contactId !== null ? $this->contacts->resolveId($conversation->contactId) : null;
        foreach ($this->store->bindingsForDevice($device->id) as $binding) {
            if (! $binding->isActive($now)) {
                continue;
            }
            if ($binding->conversationId !== null) {
                if ($binding->conversationId === $conversation->id) {
                    return true;
                }
                continue;
            }
            if ($contactId !== null && $binding->coversContact() && $this->contacts->resolveId($binding->contactId) === $contactId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Does the device hold an active login, code or shopify binding to the contact, i.e. see its whole history (0.5.5)?
     * The widget offers the emailed code for a typed address unless the device already covers the record that proved
     * it: the same answer for a known and an unknown address, since a stranger never covers anyone.
     */
    public function covers(Device $device, int $contactId): bool
    {
        return $this->bound($device, $contactId, false);
    }

    /**
     * Has the device proven anything for the contact: a contact-wide binding or a link grant to one of its
     * conversations (0.5.5)? A device that only started chats on a record that someone else proved (a typed address)
     * has not: platforms show it neither that record's name and email nor new chats staff start with the person.
     */
    public function provedFor(Device $device, int $contactId): bool
    {
        return $this->bound($device, $contactId, true);
    }

    private function bound(Device $device, int $contactId, bool $links): bool
    {
        if ($device->id === null) {
            return false;
        }
        $now = $this->clock->now();
        $contactId = $this->contacts->resolveId($contactId);
        foreach ($this->store->bindingsForDevice($device->id) as $binding) {
            if (! $binding->isActive($now) || $this->contacts->resolveId($binding->contactId) !== $contactId) {
                continue;
            }
            if ($binding->coversContact() || ($links && $binding->conversationId !== null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every conversation the device may see, newest first: the ones it started, its covered contacts' and its link
     * grants.
     *
     * @return list<Conversation>
     */
    public function visibleConversations(Device $device, ConversationStore $conversations, int $limit = 50): array
    {
        if ($device->id === null) {
            return [];
        }
        $now = $this->clock->now();
        $found = [];
        foreach ($conversations->forDevice($device->id, $limit) as $c) {
            $found[(int) $c->id] = $c;
        }
        foreach ($this->store->bindingsForDevice($device->id) as $binding) {
            if (! $binding->isActive($now)) {
                continue;
            }
            if ($binding->conversationId !== null) {
                $c = $conversations->find($binding->conversationId);
                if ($c !== null) {
                    $found[(int) $c->id] = $c;
                }
            } elseif ($binding->coversContact()) {
                foreach ($conversations->forContact($this->contacts->resolveId($binding->contactId), $limit) as $c) {
                    $found[(int) $c->id] = $c;
                }
            }
        }
        $list = array_values($found);
        usort($list, static fn (Conversation $a, Conversation $b): int => ($b->lastMessageAt ?? $b->createdAt)?->getTimestamp() <=> ($a->lastMessageAt ?? $a->createdAt)?->getTimestamp() ?: (int) $b->id <=> (int) $a->id);

        return array_slice($list, 0, $limit);
    }
}
