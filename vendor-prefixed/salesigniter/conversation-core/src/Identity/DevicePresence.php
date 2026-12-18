<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use DateTimeImmutable;
use Silc\Vendor\Psr\Clock\ClockInterface;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ContactStore;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\PresenceReader;

/**
 * The default PresenceReader: the contact is live when any device that may see the conversation (origin device,
 * devices bound to the contact, link grants for it) has `last_seen_at` within the live window. Platforms update
 * the device's `last_seen_at` on every widget beat.
 */
final class DevicePresence implements PresenceReader
{
    public function __construct(
        private readonly ContactStore $store,
        private readonly Contacts $contacts,
        private readonly ClockInterface $clock,
    ) {
    }

    public function isLive(Conversation $conversation, DateTimeImmutable $now, int $liveSeconds): bool
    {
        $last = $this->lastSeenAt($conversation);

        return $last !== null && $last->getTimestamp() >= $now->getTimestamp() - $liveSeconds;
    }

    public function lastSeenAt(Conversation $conversation): ?DateTimeImmutable
    {
        $latest = null;
        foreach ($this->devices($conversation) as $device) {
            if ($latest === null || $device->lastSeenAt > $latest) {
                $latest = $device->lastSeenAt;
            }
        }

        return $latest;
    }

    /** @return list<Device> */
    public function devices(Conversation $conversation): array
    {
        $ids = [];
        if ($conversation->originDeviceId !== null) {
            $ids[$conversation->originDeviceId] = true;
        }
        if ($conversation->contactId !== null) {
            $now = $this->clock->now();
            foreach ($this->store->bindingsForContact($this->contacts->resolveId($conversation->contactId)) as $binding) {
                if (! $binding->isActive($now)) {
                    continue;
                }
                if ($binding->coversContact() || $binding->conversationId === $conversation->id) {
                    $ids[$binding->deviceId] = true;
                }
            }
        }
        $devices = [];
        foreach (array_keys($ids) as $id) {
            $device = $this->store->findDevice($id);
            if ($device !== null) {
                $devices[] = $device;
            }
        }

        return $devices;
    }
}
