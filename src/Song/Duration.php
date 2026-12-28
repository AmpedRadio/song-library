<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

/**
 * Checks the length of a song, in seconds.
 *
 * @internal
 */
final readonly class Duration
{
    private const float LONGEST = 604_800.0;

    /**
     * In whole milliseconds. Returns null when it cannot be right.
     */
    public static function from(?float $seconds): ?float
    {
        return $seconds >= 0.001 && $seconds <= self::LONGEST ? round($seconds, 3) : null;
    }
}
