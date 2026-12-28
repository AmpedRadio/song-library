<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Lookup;

use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;

/**
 * Finds out more about a song. TrackMetadataFinder does this with Track Metadata.
 *
 * Implement this to look somewhere else. In the result, a `confidence` of 0 means that nothing was found, and
 * `problems` that a service could not answer, so that trying again soon makes sense.
 * Look for what `artistToLookUp()` and the methods like it give, because the other values can come from a wrong match.
 * A result with another artist or title is not used.
 */
interface SongFinderInterface
{
    public function find(Song $song): LookupResult;
}
