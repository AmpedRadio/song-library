<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Exception;

/**
 * Thrown when a value or setting that was passed in makes no sense.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements SongLibraryExceptionInterface {}
