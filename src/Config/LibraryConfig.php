<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Config;

use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;

/**
 * How the library recognizes songs, and how often it looks them up.
 */
final readonly class LibraryConfig
{
    private const int LONGEST_WAIT = 3_650;

    /** @var array<string, int> By the name of the service, in lowercase. */
    public array $refreshAfterDaysBySource;

    /**
     * @param float $lengthTolerance How many seconds two reported lengths may differ for the same song. A larger difference is another version.
     * @param int $refreshAfterDays When a song that was found is looked up again, because links and pictures can change.
     * @param array<string, int> $refreshAfterDaysBySource Shorter times for services that do not allow keeping their data that long, such as `['itunes' => 1]`. Case makes no difference in their names. The shortest one that applies to a song is used.
     * @param int $retryAfterDays When a song that was not found is tried again. The wait gets four times as long after every try.
     * @param int $longestRetryDays The longest of those waits.
     *
     * @throws InvalidArgumentException when a setting makes no sense
     */
    public function __construct(
        public float $lengthTolerance = 45.0,
        public int $refreshAfterDays = 30,
        array $refreshAfterDaysBySource = [],
        public int $retryAfterDays = 1,
        public int $longestRetryDays = 90,
    ) {
        $problem = match (true) {
            ! is_finite($lengthTolerance) || $lengthTolerance < 0.0 => 'lengthTolerance may not be negative',
            min([$refreshAfterDays, ...array_values($refreshAfterDaysBySource)]) < 1 => 'Every refresh time must be at least 1 day',
            max($refreshAfterDays, $longestRetryDays) > self::LONGEST_WAIT => 'No wait may be longer than ' . self::LONGEST_WAIT . ' days',
            $retryAfterDays < 1 => 'retryAfterDays must be at least 1',
            $longestRetryDays < $retryAfterDays => 'longestRetryDays may not be shorter than retryAfterDays',
            default => null,
        };

        if ($problem !== null) {
            throw new InvalidArgumentException("{$problem}.");
        }

        $this->refreshAfterDaysBySource = array_change_key_case($refreshAfterDaysBySource);
    }
}
