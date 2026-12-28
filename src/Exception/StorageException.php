<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Exception;

use RuntimeException;

/**
 * Thrown when the storage could not save or find something, such as when the database is down.
 */
final class StorageException extends RuntimeException implements SongLibraryExceptionInterface {}
