<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

/**
 * A clock that only moves when a test says so.
 */
final class FakeClock implements ClockInterface
{
    public DateTimeImmutable $time;

    public function __construct(string $time)
    {
        $this->time = new DateTimeImmutable($time);
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->time;
    }
}
