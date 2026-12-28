<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

/**
 * The computer's own clock.
 */
final readonly class SystemClock implements ClockInterface
{
    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
