<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Lookup;

use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\TrackMetadata\Exception\InvalidArgumentException;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;
use AmpedRadio\TrackMetadata\TrackProfile;
use AmpedRadio\TrackMetadata\TrackProfiler;
use Override;

/**
 * Looks songs up with the services that your TrackProfiler uses.
 */
final readonly class TrackMetadataFinder implements SongFinderInterface
{
    public function __construct(
        private TrackProfiler $profiler,
    ) {}

    #[Override]
    public function find(Song $song): LookupResult
    {
        try {
            $track = $this->profiler->fromText(
                artist: $song->artistToLookUp(),
                title: $song->titleToLookUp(),
                album: $song->album,
                duration: $song->duration,
                year: $song->year,
                label: $song->label,
                isrc: $song->isrc,
            );
        } catch (InvalidArgumentException) {
            // Nothing is left of the artist or title after cleaning, so there is nothing to look for.
            $nameless = new TrackProfile(artist: null, title: null, album: null, displayArtist: null, displayTitle: null);

            return new LookupResult(track: $nameless, original: $nameless, country: '');
        }

        return $this->profiler->lookUp($track);
    }
}
