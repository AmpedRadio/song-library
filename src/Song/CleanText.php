<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

use AmpedRadio\TrackMetadata\Name\TrackNameParser;

/**
 * Makes text from anywhere safe to store: valid UTF-8, without extra spaces, and not too long.
 */
final readonly class CleanText
{
    private const int LONGEST = 500;

    /**
     * Returns null when nothing is left.
     */
    public static function from(?string $text): ?string
    {
        $text = mb_trim(mb_substr(new TrackNameParser()->tidy($text ?? ''), 0, self::LONGEST));

        return $text === '' ? null : $text;
    }
}
