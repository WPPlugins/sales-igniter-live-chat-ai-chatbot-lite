<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

use DateTimeImmutable;
use DateTimeZone;
use Silc\Vendor\Psr\Clock\ClockInterface;

/** The wall clock, in UTC. Tests can swap the core's clock through the `silc_clock` filter. */
final class SystemClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
