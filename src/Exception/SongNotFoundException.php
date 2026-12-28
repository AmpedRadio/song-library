<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Exception;

use RuntimeException;

/**
 * Thrown when there is no song with the given ID.
 */
final class SongNotFoundException extends RuntimeException implements SongLibraryExceptionInterface {}
