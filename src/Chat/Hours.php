<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use DateTimeImmutable;
use DateTimeZone;
use SalesIgniter\LiveChat\Settings\Settings;
use Throwable;

/** Office hours (Routing and hours screen): open now, and when it opens next. */
final class Hours
{
    private const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public function __construct(private readonly Settings $settings)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->bool('hours.enabled');
    }

    public function isOpen(DateTimeImmutable $now): bool
    {
        if (! $this->enabled()) {
            return true;
        }
        $local = $now->setTimezone($this->zone());

        return $this->openAt($local);
    }

    /** The next opening time within two weeks (UTC), or null when hours are off or never open. */
    public function nextOpen(DateTimeImmutable $now): ?DateTimeImmutable
    {
        if (! $this->enabled()) {
            return null;
        }
        $local = $now->setTimezone($this->zone());
        for ($day = 0; $day < 15; $day++) {
            $date = $local->modify('+' . $day . ' days')->setTime(0, 0);
            if ($this->isHoliday($date)) {
                continue;
            }
            foreach ($this->ranges($date) as [$from]) {
                [$h, $m] = array_map('intval', explode(':', $from));
                $start = $date->setTime($h, $m);
                if ($start > $local) {
                    return $start->setTimezone(new DateTimeZone('UTC'));
                }
            }
        }

        return null;
    }

    /**
     * When the hours last closed (UTC): the end of the latest opening range before now, or a holiday's start. Null
     * when hours are off or it is open now. Operators who switched themselves on after this count as available
     * outside hours ("away unless they switch it on by hand", PLAN §7).
     */
    public function closedSince(DateTimeImmutable $now): ?DateTimeImmutable
    {
        if (! $this->enabled() || $this->isOpen($now)) {
            return null;
        }
        $local = $now->setTimezone($this->zone());
        for ($day = 0; $day < 15; $day++) {
            $date = $local->modify('-' . $day . ' days')->setTime(0, 0);
            if ($this->isHoliday($date)) {
                // a holiday counts as closed from its start
                if ($day > 0 && ! $this->isHoliday($date->modify('+1 day'))) {
                    return $date->modify('+1 day')->setTimezone(new DateTimeZone('UTC'));
                }
                continue;
            }
            $ends = [];
            foreach ($this->ranges($date) as [, $to]) {
                [$h, $m] = array_map('intval', explode(':', $to));
                $end = $to === '24:00' ? $date->modify('+1 day') : $date->setTime($h, $m);
                if ($end <= $local) {
                    $ends[] = $end;
                }
            }
            if ($ends !== []) {
                return max($ends)->setTimezone(new DateTimeZone('UTC'));
            }
            if ($day > 0 && $this->isHoliday($date->modify('+1 day'))) {
                return $date->modify('+1 day')->setTimezone(new DateTimeZone('UTC'));
            }
        }

        return new DateTimeImmutable('@0');
    }

    public function zone(): DateTimeZone
    {
        try {
            return new DateTimeZone($this->settings->string('hours.timezone') ?: 'UTC');
        } catch (Throwable) {
            return new DateTimeZone('UTC');
        }
    }

    private function openAt(DateTimeImmutable $local): bool
    {
        if ($this->isHoliday($local)) {
            return false;
        }
        $time = $local->format('H:i');
        foreach ($this->ranges($local) as [$from, $to]) {
            if ($time >= $from && $time < $to) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{string, string}> */
    private function ranges(DateTimeImmutable $local): array
    {
        $week = $this->settings->get('hours.week');
        $day = self::DAYS[(int) $local->format('N') - 1];
        $ranges = is_array($week) && isset($week[$day]) && is_array($week[$day]) ? $week[$day] : [];
        $out = [];
        foreach ($ranges as $range) {
            if (is_array($range) && count($range) === 2) {
                $out[] = [(string) $range[0], (string) $range[1]];
            }
        }

        return $out;
    }

    private function isHoliday(DateTimeImmutable $local): bool
    {
        $holidays = $this->settings->get('hours.holidays');
        if (! is_array($holidays)) {
            return false;
        }

        return in_array($local->format('m-d'), $holidays, true) || in_array($local->format('Y-m-d'), $holidays, true);
    }
}
