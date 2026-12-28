<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

/**
 * How far the library is with a song.
 */
enum SongStatus: string
{
    /** Saved, but not looked up yet, or no service could be reached so far. */
    case New = 'new';

    case Found = 'found';

    /** Nothing fitted. It is tried again later, because new songs can take a while to appear. */
    case NotFound = 'not-found';
}
