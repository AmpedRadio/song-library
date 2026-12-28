<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests;

use AmpedRadio\SongLibrary\Lookup\SongFinderInterface;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;
use AmpedRadio\TrackMetadata\TrackProfile;
use AmpedRadio\TrackMetadata\TrackProfiler;
use Closure;
use Override;

/**
 * Gives prepared answers, and finds nothing for all other songs.
 */
final class FakeFinder implements SongFinderInterface
{
    /** @var list<string> The titles that were looked up. */
    public array $lookedUp = [];

    /** @var array<string, LookupResult> By title. */
    private array $answers = [];

    /** @var (Closure(): mixed)|null */
    private ?Closure $meanwhile = null;

    /**
     * @param list<ServiceLink> $links
     * @param list<ArtworkLink> $artwork
     * @param array<string, string> $problems
     * @param list<ArtistImage> $artistImages
     */
    public function answer(
        string $for,
        string $artist,
        string $title,
        float $confidence = 1.0,
        ?string $album = null,
        ?string $isrc = null,
        array $links = [],
        array $artwork = [],
        array $problems = [],
        array $artistImages = [],
    ): void {
        $track = new TrackProfiler()->fromText($artist, $title, album: $album, isrc: $isrc);
        $this->answers[$for] = new LookupResult($track, $track, 'US', $confidence, $links, $artwork, problems: $problems, artistImages: $artistImages);
    }

    public function fail(string $for): void
    {
        $this->answers[$for] = $this->nothing(['itunes' => 'It is down.']);
    }

    public function forget(string $for): void
    {
        unset($this->answers[$for]);
    }

    /**
     * @param Closure(): mixed $work What happens during the next lookup.
     */
    public function during(Closure $work): void
    {
        $this->meanwhile = $work;
    }

    #[Override]
    public function find(Song $song): LookupResult
    {
        $this->lookedUp[] = $song->titleToLookUp();
        [$work, $this->meanwhile] = [$this->meanwhile, null];

        if ($work !== null) {
            $work();
        }

        return $this->answers[$song->titleToLookUp()] ?? $this->nothing();
    }

    /**
     * @param array<string, string> $problems
     */
    private function nothing(array $problems = []): LookupResult
    {
        $track = new TrackProfile(artist: null, title: null, album: null, displayArtist: null, displayTitle: null);

        return new LookupResult($track, $track, 'US', problems: $problems);
    }
}
