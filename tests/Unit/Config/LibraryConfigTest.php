<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit\Config;

use AmpedRadio\SongLibrary\Config\LibraryConfig;
use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LibraryConfigTest extends TestCase
{
    /**
     * @param Closure(): LibraryConfig $create
     */
    #[Test]
    #[DataProvider('badSettings')]
    public function it_refuses_settings_that_make_no_sense(Closure $create, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs($message);

        $create();
    }

    /**
     * @return iterable<string, array{Closure(): LibraryConfig, string}>
     */
    public static function badSettings(): iterable
    {
        yield 'negative tolerance' => [static fn(): LibraryConfig => new LibraryConfig(lengthTolerance: -1.0), 'lengthTolerance may not be negative.'];
        yield 'tolerance is not a number' => [static fn(): LibraryConfig => new LibraryConfig(lengthTolerance: NAN), 'lengthTolerance may not be negative.'];
        yield 'no refresh time' => [static fn(): LibraryConfig => new LibraryConfig(refreshAfterDays: 0), 'Every refresh time must be at least 1 day.'];
        yield 'no refresh time for a service' => [static fn(): LibraryConfig => new LibraryConfig(refreshAfterDaysBySource: ['itunes' => 0]), 'Every refresh time must be at least 1 day.'];
        yield 'no retry time' => [static fn(): LibraryConfig => new LibraryConfig(retryAfterDays: 0), 'retryAfterDays must be at least 1.'];
        yield 'longest wait is shorter' => [static fn(): LibraryConfig => new LibraryConfig(retryAfterDays: 5, longestRetryDays: 4), 'longestRetryDays may not be shorter than retryAfterDays.'];
        yield 'far too long' => [static fn(): LibraryConfig => new LibraryConfig(refreshAfterDays: 3651), 'No wait may be longer than 3650 days.'];
    }
}
