<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Keeps every time in UTC and in whole milliseconds, so that it is the same before and after it is stored.
 */
final readonly class UtcTime
{
    public static function from(DateTimeImmutable $time): DateTimeImmutable
    {
        $time = $time->setTimezone(new DateTimeZone('UTC'));

        return $time->setMicrosecond((int) $time->format('v') * 1000);
    }

    public static function add(DateTimeImmutable $time, float $seconds): DateTimeImmutable
    {
        return $time->modify(sprintf('%+d milliseconds', (int) round($seconds * 1000)));
    }

    /**
     * How many seconds the second time is after the first. Negative when it is before.
     */
    public static function between(DateTimeImmutable $first, DateTimeImmutable $second): float
    {
        return ((int) $second->format('Uv') - (int) $first->format('Uv')) / 1000;
    }

    public static function latest(DateTimeImmutable $first, DateTimeImmutable $second): DateTimeImmutable
    {
        return $first > $second ? $first : $second;
    }
}
