<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

use AmpedRadio\TrackMetadata\Name\TrackNameParser;

/**
 * Makes text from anywhere safe to store: valid UTF-8, without extra spaces or invisible characters, and not too long.
 */
final readonly class CleanText
{
    private const int LONGEST = 500;

    /** Control characters, and those that change the order of others. Emoji and some languages need the ones that join. */
    private const string INVISIBLE = '/[\p{Cc}\x{00AD}\x{061C}\x{180E}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}\x{FFF9}-\x{FFFB}]/u';

    /**
     * Returns null when nothing is left.
     */
    public static function from(?string $text): ?string
    {
        $text = preg_replace(self::INVISIBLE, '', new TrackNameParser()->tidy($text ?? '')) ?? '';
        $text = mb_trim(mb_substr($text, 0, self::LONGEST));

        return $text === '' ? null : $text;
    }
}
