<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Exception;

use Throwable;

/**
 * Everything this package throws on purpose implements this, so one catch covers it all.
 */
interface SongLibraryExceptionInterface extends Throwable {}
