<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Routing;

use DateTimeImmutable;

/**
 * Operator availability (CORE-SPEC §1.1 item 5): online = the toggle is on AND the app sent a heartbeat within
 * `operator_heartbeat_seconds`; away = online but idle for `operator_away_after_seconds`; available = online, not
 * away and under the chat limit. Office hours are the platform's (it passes toggleOn = false outside hours).
 */
final class OperatorAvailability
{
    public const ONLINE = 'online';

    public const AWAY = 'away';

    public const OFFLINE = 'offline';

    public function __construct(
        private readonly int $heartbeatSeconds = 120,
        private readonly int $awayAfterSeconds = 300,
    ) {
    }

    public function status(OperatorPresence $p, DateTimeImmutable $now): string
    {
        if (! $p->toggleOn || $p->lastHeartbeatAt === null
            || $p->lastHeartbeatAt->getTimestamp() < $now->getTimestamp() - $this->heartbeatSeconds) {
            return self::OFFLINE;
        }
        $activity = $p->lastActivityAt ?? $p->lastHeartbeatAt;
        if ($this->awayAfterSeconds > 0 && $activity->getTimestamp() < $now->getTimestamp() - $this->awayAfterSeconds) {
            return self::AWAY;
        }

        return self::ONLINE;
    }

    public function isOnline(OperatorPresence $p, DateTimeImmutable $now): bool
    {
        return $this->status($p, $now) !== self::OFFLINE;
    }

    public function isAvailable(OperatorPresence $p, DateTimeImmutable $now): bool
    {
        return $this->status($p, $now) === self::ONLINE
            && ($p->maxChats <= 0 || $p->activeChats < $p->maxChats);
    }

    /** @param iterable<OperatorPresence> $operators */
    public function anyAvailable(iterable $operators, DateTimeImmutable $now, ?string $group = null): bool
    {
        foreach ($operators as $p) {
            if ($this->isAvailable($p, $now) && ($group === null || in_array($group, $p->groups, true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Picks an available operator: `least_busy` (fewest active chats, then longest since assigned) or
     * `round_robin` (longest since assigned). Null when nobody is available.
     *
     * @param iterable<OperatorPresence> $operators
     */
    public function pick(iterable $operators, DateTimeImmutable $now, string $strategy = 'round_robin', ?string $group = null): ?int
    {
        $candidates = [];
        foreach ($operators as $p) {
            if ($this->isAvailable($p, $now) && ($group === null || in_array($group, $p->groups, true))) {
                $candidates[] = $p;
            }
        }
        if ($candidates === []) {
            return null;
        }
        usort($candidates, static function (OperatorPresence $a, OperatorPresence $b) use ($strategy): int {
            if ($strategy === 'least_busy' && $a->activeChats !== $b->activeChats) {
                return $a->activeChats <=> $b->activeChats;
            }
            $ta = $a->lastAssignedAt?->getTimestamp() ?? 0;
            $tb = $b->lastAssignedAt?->getTimestamp() ?? 0;

            return $ta <=> $tb ?: $a->operatorId <=> $b->operatorId;
        });

        return $candidates[0]->operatorId;
    }
}
