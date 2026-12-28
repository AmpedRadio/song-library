<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Storage;

use AmpedRadio\SongLibrary\Song\Song;

/**
 * One page of songs, the newest first.
 */
final readonly class SongPage
{
    /**
     * @param list<Song> $songs
     * @param string|null $next Pass this as `olderThan` to get the next page. Null on the last page.
     */
    public function __construct(
        public array $songs,
        public ?string $next = null,
    ) {}
}
