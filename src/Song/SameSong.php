<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

use AmpedRadio\TrackMetadata\Lookup\MatchScorer;
use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;

/**
 * Tells whether names that are not spelled the same can still be about one song.
 *
 * An ISRC is never enough. Anyone can send one that belongs to another song.
 *
 * @internal
 */
final readonly class SameSong
{
    public function __construct(
        private MatchScorer $scorer,
        private TrackNameParser $names = new TrackNameParser(),
    ) {}

    /**
     * Whether one of the names of a song agrees. Versions have to be the same.
     */
    public function hasNames(Song $song, string $artist, string $title): bool
    {
        return SongKey::versions($song->titleToLookUp()) === SongKey::versions($title)
            && array_any([$song->titleToLookUp(), $song->title], fn(string $known): bool => $this->isTitle($known, $title))
            && array_any([$song->artistToLookUp(), $song->artist], fn(string $known): bool => $this->isArtist($known, $artist));
    }

    public function isSame(Song $song, Song $other): bool
    {
        return $this->hasNames($other, $song->artistToLookUp(), $song->titleToLookUp())
            || $this->hasNames($other, $song->artist, $song->title)
            // The version can be hidden in the name that is shown.
            || (SongKey::forSong($song) === SongKey::forSong($other));
    }

    public function isTitle(string $first, string $second): bool
    {
        return $this->scorer->areSimilar($this->names->title($first)->name, $this->names->title($second)->name);
    }

    /**
     * Also when one of them is credited in the other, such as "Prince" in "Prince & The Revolution".
     */
    public function isArtist(string $first, string $second): bool
    {
        return $this->isCredited($first, $second) || $this->isCredited($second, $first);
    }

    /**
     * Also when one is only a part of the other, such as "Kendrick" for "Kendrick Lamar". Stations shorten names.
     */
    public function isLikelyArtist(string $first, string $second): bool
    {
        [$words, $others] = [explode(' ', PlainText::from($first)), explode(' ', PlainText::from($second))];

        return array_diff($words, $others) === [] || array_diff($others, $words) === [] || $this->isArtist($first, $second);
    }

    private function isCredited(string $artist, string $credit): bool
    {
        return $this->scorer->areSameArtist(
            new TrackQuery(artist: $this->names->artist($artist)->name, title: ''),
            new TrackCandidate(source: '', id: '', artist: $credit, title: ''),
        );
    }
}
