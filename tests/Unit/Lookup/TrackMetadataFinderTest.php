<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit\Lookup;

use AmpedRadio\SongLibrary\Lookup\TrackMetadataFinder;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;
use AmpedRadio\TrackMetadata\TrackProfiler;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TrackMetadataFinderTest extends TestCase
{
    #[Test]
    public function it_looks_up_the_reported_names_with_everything_known(): void
    {
        $source = self::createMock(SourceInterface::class);
        $source->method('name')->willReturn('test');
        $source->expects(self::once())->method('search')
            ->with(self::callback(static fn(TrackQuery $query): bool => [$query->artist, $query->title, $query->isrc, $query->duration]
                === ['santana', 'smooth', 'USAR19900301', 294.0]))
            ->willReturn([new TrackCandidate('test', '1', 'Santana', 'Smooth')]);
        $source->method('complete')->willReturnArgument(0);

        $result = $this->finder($source)->find($this->song('santana', 'smooth')->withDetailsFrom(
            new SongReport('santana', 'smooth', isrc: 'USAR19900301', duration: 294.0),
        ));

        self::assertSame('Santana', $result->track->displayArtist);
        self::assertGreaterThan(0.8, $result->confidence);
    }

    #[Test]
    public function it_finds_nothing_when_there_is_no_name_to_look_for(): void
    {
        $source = self::createMock(SourceInterface::class);
        $source->expects(self::never())->method('search');

        $result = $this->finder($source)->find($this->song('Artist', ' '));

        self::assertSame(0.0, $result->confidence);
        self::assertSame([], $result->problems);
    }

    private function finder(SourceInterface $source): TrackMetadataFinder
    {
        return new TrackMetadataFinder(new TrackProfiler(new ProfilerConfig(sources: [$source])));
    }

    private function song(string $artist, string $title): Song
    {
        return new Song('1', $artist, $title, $artist, $title, new DateTimeImmutable());
    }
}
