<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit\Song;

use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use AmpedRadio\SongLibrary\Song\SongReport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SongReportTest extends TestCase
{
    #[Test]
    public function it_cleans_text(): void
    {
        $report = new SongReport("  Simon  &  Garfunkel\x00 ", "The  Boxer\n", album: ' ', isrc: 'us-sm1-69-00001');

        self::assertSame('Simon & Garfunkel', $report->artist);
        self::assertSame('The Boxer', $report->title);
        self::assertNull($report->album);
        self::assertSame('USSM16900001', $report->isrc);
    }

    #[Test]
    #[TestWith([0.0])]
    #[TestWith([-5.0])]
    #[TestWith([NAN])]
    #[TestWith([INF])]
    #[TestWith([9_000_000.0])]
    public function it_leaves_out_details_that_cannot_be_right(float $duration): void
    {
        $report = new SongReport('Artist', 'Title', isrc: 'unknown', duration: $duration);

        self::assertNull($report->isrc);
        self::assertNull($report->duration);
    }

    #[Test]
    #[TestWith(['', 'Title', 'The artist is empty.'])]
    #[TestWith(['Artist', "\t ", 'The title is empty.'])]
    public function it_needs_an_artist_and_a_title(string $artist, string $title, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs($message);

        new SongReport($artist, $title);
    }
}
