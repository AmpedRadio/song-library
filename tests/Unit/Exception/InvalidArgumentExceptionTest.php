<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit\Exception;

use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use AmpedRadio\SongLibrary\Exception\SongLibraryExceptionInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InvalidArgumentExceptionTest extends TestCase
{
    #[Test]
    public function it_can_be_caught_with_everything_else_the_package_throws(): void
    {
        $this->expectException(SongLibraryExceptionInterface::class);

        throw new InvalidArgumentException('The station is empty.');
    }
}
