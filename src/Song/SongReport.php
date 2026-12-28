<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use AmpedRadio\TrackMetadata\Name\IsrcParser;

/**
 * A song as a station or file names it.
 *
 * Only the artist and title are required. The length helps to tell a short and a long version apart. Text is
 * cleaned here, and details that cannot be right are left out.
 */
final readonly class SongReport
{
    private const float LONGEST_DURATION = 604_800.0;

    public string $artist;

    public string $title;

    public ?string $album;

    public ?string $label;

    public ?string $isrc;

    /** In seconds. */
    public ?float $duration;

    /**
     * @param string $title With the version, if there is one, such as "Smooth (Live)".
     * @param float|null $duration The length of the song in seconds, not how long it was played.
     *
     * @throws InvalidArgumentException when the artist or title is empty
     */
    public function __construct(
        string $artist,
        string $title,
        ?string $album = null,
        ?string $label = null,
        ?string $isrc = null,
        ?float $duration = null,
    ) {
        $this->artist = CleanText::from($artist) ?? throw new InvalidArgumentException('The artist is empty.');
        $this->title = CleanText::from($title) ?? throw new InvalidArgumentException('The title is empty.');
        $this->album = CleanText::from($album);
        $this->label = CleanText::from($label);
        $this->isrc = $isrc === null ? null : new IsrcParser()->parse($isrc);
        $this->duration = $duration > 0.0 && $duration <= self::LONGEST_DURATION ? round($duration, 3) : null;
    }
}
