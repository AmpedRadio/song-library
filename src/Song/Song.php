<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

use AmpedRadio\SongLibrary\Storage\LinkJson;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;
use AmpedRadio\TrackMetadata\Name\IsrcParser;
use DateTimeImmutable;
use NoDiscard;

/**
 * A song in the library, with everything that was found about it.
 *
 * Songs never change. Every change gives a new one. Times are in UTC.
 */
final readonly class Song
{
    /**
     * @param string $artist The best name known, ready to show.
     * @param string $title The best title known, ready to show.
     * @param string $originalArtist As it was first reported. This never changes.
     * @param string $originalTitle As it was first reported. This never changes.
     * @param float|null $duration In seconds.
     * @param list<ServiceLink> $links One per music service.
     * @param list<ArtworkLink> $artwork The suggested one is first.
     * @param list<ArtistImage> $artistImages
     * @param float $confidence How sure the match is, from 0 to 1.
     * @param int $misses How many times in a row nothing was found.
     * @param DateTimeImmutable|null $nextLookUpAt Null when the song is not looked up any more.
     * @param list<string> $correctedFields What a person has set, such as "title". A lookup never changes these.
     * @param string|null $mergedInto The ID of the song that this one turned out to be.
     * @param string|null $reportedAlbum As the first station or file gave it. Only what was reported or corrected is used for lookups, so that a wrong match cannot confirm itself.
     * @param int $failures How many times in a row a service could not answer.
     */
    public function __construct(
        public string $id,
        public string $artist,
        public string $title,
        public string $originalArtist,
        public string $originalTitle,
        public DateTimeImmutable $createdAt,
        public SongStatus $status = SongStatus::New,
        public ?string $album = null,
        public ?string $label = null,
        public ?string $isrc = null,
        public ?string $genre = null,
        public ?int $year = null,
        public ?float $duration = null,
        public array $links = [],
        public array $artwork = [],
        public array $artistImages = [],
        public float $confidence = 0.0,
        public int $misses = 0,
        public ?DateTimeImmutable $lookedUpAt = null,
        public ?DateTimeImmutable $nextLookUpAt = null,
        public array $correctedFields = [],
        public ?string $mergedInto = null,
        public ?string $reportedAlbum = null,
        public ?string $reportedLabel = null,
        public ?string $reportedIsrc = null,
        public int $failures = 0,
    ) {}

    /**
     * The artist to look up: the corrected one, or else the one that was reported.
     */
    public function artistToLookUp(): string
    {
        return $this->isCorrected('artist') ? $this->artist : $this->originalArtist;
    }

    /**
     * The title to look up, with its version: the corrected one, or else the one that was reported.
     */
    public function titleToLookUp(): string
    {
        return $this->isCorrected('title') ? $this->title : $this->originalTitle;
    }

    public function albumToLookUp(): ?string
    {
        return $this->isCorrected('album') ? $this->album : $this->reportedAlbum;
    }

    public function labelToLookUp(): ?string
    {
        return $this->isCorrected('label') ? $this->label : $this->reportedLabel;
    }

    public function isrcToLookUp(): ?string
    {
        return $this->isCorrected('isrc') ? $this->isrc : $this->reportedIsrc;
    }

    public function isCorrected(string $field): bool
    {
        return in_array($field, $this->correctedFields, strict: true);
    }

    /**
     * Whether a report has nothing to add.
     */
    public function hasDetailsFrom(SongReport $report): bool
    {
        $details = ['album' => [$report->album, $this->album], 'label' => [$report->label, $this->label]];

        return array_all($details, fn(array $values, string $field): bool => $values[0] === null || $values[1] !== null || $this->isCorrected($field));
    }

    /**
     * Shows an album and label until a lookup finds them. One wrong ISRC or length would mix songs up for every station,
     * so those only come from the first report.
     */
    #[NoDiscard]
    public function withDetailsFrom(SongReport $report): self
    {
        return $this->withMissing($report->album, $report->label, null, null);
    }

    #[NoDiscard]
    public function dueAt(?DateTimeImmutable $time): self
    {
        return clone($this, ['nextLookUpAt' => $time]);
    }

    /**
     * Takes over what a lookup found. What a person corrected stays.
     */
    #[NoDiscard]
    public function found(LookupResult $result, DateTimeImmutable $at): self
    {
        $track = $result->track;
        $isComplete = $result->problems === [];
        $artist = CleanText::from($track->displayArtist) ?? $this->artist;
        $title = CleanText::from($track->displayTitle) ?? $this->title;
        [$links, $artwork, $artistImages] = [LinkJson::safeLinks($result->links), LinkJson::safeArtwork($result->artwork), LinkJson::safeArtistImages($result->artistImages)];
        // What was found before is of no use when it was about another song.
        $isSame = SongKey::forNames($artist, $title) === SongKey::forNames($this->artist, $this->title);
        $known = $this->status === SongStatus::Found && ! $isSame ? $this->withoutFindings() : $this;
        $values = [
            'artist' => $artist,
            'title' => $title,
            'album' => CleanText::from($track->album) ?? $known->album,
            'label' => CleanText::from($track->label) ?? $known->label,
            'isrc' => ($track->isrc === null ? null : new IsrcParser()->parse($track->isrc)) ?? $known->isrc,
        ];

        return clone($this, [
            ...array_filter($values, fn(string $field): bool => ! $this->isCorrected($field), ARRAY_FILTER_USE_KEY),
            'genre' => CleanText::from($track->genre) ?? $known->genre,
            'year' => $track->year >= 1000 && $track->year <= 9999 ? $track->year : $known->year,
            // A service that could not be reached may have supplied some of these the last time.
            'links' => $isComplete ? $links : $this->combinedLinks($links, $known->links),
            'artwork' => $isComplete || $artwork !== [] ? $artwork : $known->artwork,
            'artistImages' => $isComplete || $artistImages !== [] ? $artistImages : $known->artistImages,
            'status' => SongStatus::Found,
            'confidence' => min(1.0, $result->confidence),
            'misses' => 0,
            'failures' => $isComplete ? 0 : $this->failures + 1,
            'lookedUpAt' => $at,
        ]);
    }

    /**
     * Notes that nothing was found. A song that was found before keeps what it has.
     */
    #[NoDiscard]
    public function notFound(DateTimeImmutable $at, DateTimeImmutable $next): self
    {
        return clone($this, [
            'status' => $this->status === SongStatus::Found ? SongStatus::Found : SongStatus::NotFound,
            'misses' => $this->misses + 1,
            'failures' => 0,
            'lookedUpAt' => $at,
            'nextLookUpAt' => $next,
        ]);
    }

    /**
     * Notes that a lookup failed, without saying anything about the song.
     */
    #[NoDiscard]
    public function notAnswered(DateTimeImmutable $at, DateTimeImmutable $next): self
    {
        return clone($this, ['failures' => $this->failures + 1, 'lookedUpAt' => $at, 'nextLookUpAt' => $next]);
    }

    /**
     * @param array{artist?: string, title?: string, album?: string|null, label?: string|null, isrc?: string|null, duration?: float|null} $values
     */
    #[NoDiscard]
    public function correctedWith(array $values): self
    {
        return clone($this, [
            ...$values,
            'correctedFields' => array_values(array_unique([...$this->correctedFields, ...array_keys($values)])),
        ]);
    }

    /**
     * Forgets what was found, because it was about another song.
     */
    #[NoDiscard]
    public function startedOver(DateTimeImmutable $next): self
    {
        $song = clone($this, ['reportedAlbum' => null, 'reportedLabel' => null, 'reportedIsrc' => null]);

        return clone($song->withoutFindings(), [
            'status' => SongStatus::New,
            'confidence' => 0.0,
            'misses' => 0,
            'failures' => 0,
            'lookedUpAt' => null,
            'nextLookUpAt' => $next,
        ]);
    }

    /**
     * Takes over what another entry for the same song knows, and this one does not.
     */
    #[NoDiscard]
    public function combinedWith(self $other): self
    {
        $corrected = ['album' => $other->album, 'label' => $other->label, 'isrc' => $other->isrc, 'duration' => $other->duration];
        $song = $this
            ->correctedWith(array_filter($corrected, fn(string $field): bool => $other->isCorrected($field) && ! $this->isCorrected($field), ARRAY_FILTER_USE_KEY))
            ->withMissing($other->album, $other->label, $other->isrc, $other->duration);
        $song = clone($song, [
            'reportedAlbum' => $this->reportedAlbum ?? $other->reportedAlbum,
            'reportedLabel' => $this->reportedLabel ?? $other->reportedLabel,
            'reportedIsrc' => $this->reportedIsrc ?? $other->reportedIsrc,
        ]);

        if ($this->status === SongStatus::Found || $other->status !== SongStatus::Found) {
            return $song;
        }

        $names = ['artist' => $other->artist, 'title' => $other->title];

        return clone($song, [
            ...array_filter($names, fn(string $field): bool => ! $this->isCorrected($field), ARRAY_FILTER_USE_KEY),
            'genre' => $other->genre,
            'year' => $other->year,
            'links' => $other->links,
            'artwork' => $other->artwork,
            'artistImages' => $other->artistImages,
            'status' => $other->status,
            'confidence' => $other->confidence,
            'misses' => $other->misses,
            'failures' => $other->failures,
            'lookedUpAt' => $other->lookedUpAt,
            'nextLookUpAt' => $other->nextLookUpAt,
        ]);
    }

    /**
     * @return list<string> The names of the services that the links and pictures came from.
     */
    public function sources(): array
    {
        return array_values(array_unique(array_map(
            static fn(ServiceLink|ArtworkLink|ArtistImage $link): string => $link->source,
            [...$this->links, ...$this->artwork, ...$this->artistImages],
        )));
    }

    #[NoDiscard]
    public function mergedInto(string $id): self
    {
        return clone($this, ['mergedInto' => $id, 'nextLookUpAt' => null]);
    }

    /**
     * To look it up by its names alone.
     */
    #[NoDiscard]
    public function withoutIsrc(): self
    {
        return clone($this, ['isrc' => null, 'reportedIsrc' => null]);
    }

    /**
     * Makes a merged song one of its own again, with the names it had.
     */
    #[NoDiscard]
    public function separated(DateTimeImmutable $next): self
    {
        return clone($this->withConfirmedNames(), ['mergedInto' => null, 'nextLookUpAt' => $next]);
    }

    /**
     * Forgets everything that may have come from a song that was merged into this one by mistake.
     */
    #[NoDiscard]
    public function withoutDetailsOf(self $other, DateTimeImmutable $next): self
    {
        $own = ['album' => $this->album, 'label' => $this->label, 'isrc' => $this->isrc, 'duration' => $this->duration];
        $others = ['album' => $other->album, 'label' => $other->label, 'isrc' => $other->isrc, 'duration' => $other->duration];
        $taken = array_filter($own, static fn(string|float|null $value, string $field): bool => $value === $others[$field] && $other->isCorrected($field), ARRAY_FILTER_USE_BOTH);
        $song = clone($this, ['correctedFields' => array_values(array_diff($this->correctedFields, array_keys($taken)))]);

        return clone($song->withConfirmedNames()->startedOver($next), [
            'duration' => $song->isCorrected('duration') || $this->duration !== $other->duration ? $this->duration : null,
        ]);
    }

    /**
     * Songs that a person named are never joined without a person's help.
     */
    private function withConfirmedNames(): self
    {
        return $this->correctedWith(['artist' => $this->artist, 'title' => $this->title]);
    }

    /**
     * Only what was reported or corrected, apart from the names.
     */
    private function withoutFindings(): self
    {
        return clone($this, [
            'album' => $this->albumToLookUp(),
            'label' => $this->labelToLookUp(),
            'isrc' => $this->isrcToLookUp(),
            'genre' => null,
            'year' => null,
            'links' => [],
            'artwork' => [],
            'artistImages' => [],
        ]);
    }

    private function withMissing(?string $album, ?string $label, ?string $isrc, ?float $duration): self
    {
        $values = ['album' => $this->album ?? $album, 'label' => $this->label ?? $label, 'isrc' => $this->isrc ?? $isrc, 'duration' => $this->duration ?? $duration];

        // A person may have emptied one on purpose.
        return clone($this, array_filter($values, fn(string $field): bool => ! $this->isCorrected($field), ARRAY_FILTER_USE_KEY));
    }

    /**
     * @param list<ServiceLink> $links
     * @param list<ServiceLink> $older
     *
     * @return list<ServiceLink>
     */
    private function combinedLinks(array $links, array $older): array
    {
        foreach ($older as $link) {
            if (! array_any($links, static fn(ServiceLink $other): bool => $other->service === $link->service)) {
                $links[] = $link;
            }
        }

        return $links;
    }
}
