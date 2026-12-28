<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Name\TrackVersion;
use AmpedRadio\TrackMetadata\Name\VersionType;

/**
 * Makes the keys that songs are recognized by.
 *
 * Case, accents, punctuation, a leading "The" and featured artists make no difference, and neither does a
 * remaster. Any other version, such as a live one, is another song, and so are two different remixes.
 */
final readonly class SongKey
{
    /**
     * The key of the best names known. The version comes from the reported title, because it can be hidden in the other.
     */
    public static function forSong(Song $song): string
    {
        return self::make($song->artist, $song->title, self::versions($song->titleToLookUp()));
    }

    public static function forNames(string $artist, string $title): string
    {
        return self::make($artist, $title, self::versions($title));
    }

    public static function forIsrc(string $isrc): string
    {
        return "isrc:{$isrc}";
    }

    /**
     * @return list<string> In a fixed order.
     */
    public static function versions(string $title): array
    {
        $versions = array_map(static fn(TrackVersion $version): ?string => match ($version->type) {
            VersionType::Remaster => null,
            // There can be many of these, by different people or from different concerts.
            VersionType::Remix, VersionType::Live => $version->type->value . ' ' . PlainText::from($version->label),
            default => $version->type->value,
        }, new TrackNameParser()->title($title)->versions);
        $versions = array_values(array_unique(array_filter($versions, is_string(...))));
        sort($versions);

        return $versions;
    }

    /**
     * @param list<string> $versions
     */
    private static function make(string $artist, string $title, array $versions): string
    {
        $names = new TrackNameParser();
        $plainArtist = preg_replace('/^the /', '', PlainText::from($names->artist($artist)->name));
        $plainTitle = PlainText::from($names->title($title)->name);

        return 'names:' . hash('sha256', implode("\n", [$plainArtist, $plainTitle, ...$versions]));
    }
}
