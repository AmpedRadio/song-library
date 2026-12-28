<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit;

use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use AmpedRadio\SongLibrary\Exception\SongNotFoundException;
use AmpedRadio\SongLibrary\Exception\StorageException;
use AmpedRadio\SongLibrary\Lookup\SongFinderInterface;
use AmpedRadio\SongLibrary\Lookup\TrackMetadataFinder;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\Song\SongStatus;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\MemorySongStorage;
use AmpedRadio\SongLibrary\Tests\FakeClock;
use AmpedRadio\SongLibrary\Tests\FakeFinder;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;
use AmpedRadio\TrackMetadata\TrackProfile;
use AmpedRadio\TrackMetadata\TrackProfiler;
use Closure;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * One station or service that is wrong, or hostile, must not spoil songs for the others.
 */
final class SongLibrarySafetyTest extends TestCase
{
    private const string SMOOTH = 'USAR19900301';

    private const string MARIA = 'USAR19900302';

    private FakeFinder $finder;

    private FakeClock $clock;

    private MemorySongStorage $storage;

    private SongLibrary $library;

    #[Override]
    protected function setUp(): void
    {
        $this->finder = new FakeFinder();
        $this->clock = new FakeClock('2026-12-27 12:00:00 UTC');
        $this->storage = new MemorySongStorage();
        $this->library = $this->library($this->finder);
    }

    #[Test]
    public function it_does_not_turn_a_song_into_the_one_with_a_reported_isrc(): void
    {
        $this->library = $this->library($this->musicBrainz());
        $smooth = $this->remember('Santana', 'Smooth');
        $this->remember('Santana', 'Maria Maria');
        $this->library->lookUpDue();
        $this->remember('Santana', 'Smooth', isrc: self::MARIA);
        $this->clock->time = $this->clock->time->modify('+31 days');
        $this->library->lookUpDue();

        $song = $this->remember('Santana', 'Smooth');
        self::assertSame([$smooth->id, 'Smooth', self::SMOOTH], [$song->id, $song->title, $song->isrc]);
    }

    #[Test]
    public function it_finds_a_song_by_its_names_when_the_first_report_had_a_wrong_isrc(): void
    {
        $this->library = $this->library($this->musicBrainz());
        $this->remember('Santana', 'Smooth', isrc: self::MARIA);
        [$song] = $this->library->lookUpDue();

        self::assertSame([SongStatus::Found, 'Smooth', self::SMOOTH], [$song->status, $song->title, $song->isrc]);
    }

    #[Test]
    public function it_replaces_a_wrong_isrc_when_the_names_found_the_song(): void
    {
        // Some services look for the names by themselves when the ISRC does not fit.
        $smooth = new TrackCandidate('test', '1', 'Santana', 'Smooth', isrcs: [self::SMOOTH]);
        $this->library = $this->library($this->service(static fn(): array => [$smooth]));
        $this->remember('Santana', 'Smooth', isrc: self::MARIA);

        self::assertSame(self::SMOOTH, $this->library->lookUpDue()[0]->isrc);
    }

    /**
     * @param list<string>|null $isrcs
     */
    #[Test]
    #[TestWith([[self::SMOOTH, self::MARIA], 1], 'it has the ISRC')]
    #[TestWith([[], 1], 'it has no ISRC')]
    #[TestWith([[self::MARIA], 2], 'it has another ISRC')]
    #[TestWith([null, 2], 'nothing is found')]
    public function it_only_looks_again_when_the_isrc_is_in_doubt(?array $isrcs, int $times): void
    {
        $searches = 0;
        $found = $isrcs === null ? [] : [new TrackCandidate('test', '1', 'Santana', 'Smooth', isrcs: $isrcs)];
        $this->library = $this->library($this->service(static function () use (&$searches, $found): array {
            $searches++;

            return $found;
        }));
        $this->remember('Santana', 'Smooth', isrc: self::SMOOTH);
        $this->library->lookUpDue();

        self::assertSame($times, $searches);
    }

    #[Test]
    public function it_looks_again_after_another_song_was_found_even_when_a_service_is_down(): void
    {
        $this->finder->answer('Smooth', 'Santana', 'Maria Maria', problems: ['test' => 'It is down.']);
        $this->remember('Santana', 'Smooth', isrc: self::MARIA);
        $this->library->lookUpDue();

        self::assertSame(['Smooth', 'Smooth'], $this->finder->lookedUp);
    }

    #[Test]
    public function it_does_not_look_again_when_a_service_is_down(): void
    {
        $this->finder->fail('Smooth');
        $this->remember('Santana', 'Smooth', isrc: self::SMOOTH);
        $this->library->lookUpDue();

        self::assertSame(['Smooth'], $this->finder->lookedUp);
    }

    #[Test]
    #[TestWith(['Someone Else', 'Smooth'])]
    #[TestWith(['Santana', 'Maria Maria'])]
    public function it_does_not_use_a_result_about_another_song(string $artist, string $title): void
    {
        $this->finder->answer('Smooth', $artist, $title);
        $song = $this->library->lookUp($this->remember('Santana', 'Smooth')->id);

        self::assertSame([SongStatus::NotFound, 'Santana', 'Smooth'], [$song->status, $song->artist, $song->title]);
        self::assertSame(['Smooth'], $this->finder->lookedUp);
    }

    #[Test]
    #[TestWith(['Kendrick', 'Kendrick Lamar'])]
    #[TestWith(['Kendrick Lamar', 'Kendrick'])]
    #[TestWith(['Prince', 'Prince & The Revolution'])]
    #[TestWith(['Santanna', 'Santana'])]
    public function it_uses_a_result_with_a_longer_or_shorter_artist(string $reported, string $found): void
    {
        $this->finder->answer('Song', $found, 'Song');

        self::assertSame($found, $this->library->lookUp($this->remember($reported, 'Song')->id)->artist);
    }

    #[Test]
    public function it_follows_an_isrc_that_a_person_typed(): void
    {
        $id = $this->remember('Unknown', 'Track 01')->id;
        $this->library->correct($id, isrc: self::SMOOTH);
        $this->finder->answer('Track 01', 'Santana', 'Smooth');

        self::assertSame('Smooth', $this->library->lookUp($id)->title);
    }

    #[Test]
    public function it_does_not_give_a_song_to_the_artist_with_a_reported_isrc(): void
    {
        $adele = $this->remember('Adele', 'Hello', isrc: self::SMOOTH);
        $this->clock->time = $this->clock->time->modify('+1 second');
        $lionel = $this->remember('Lionel Richie', 'Hello');
        $this->remember('Lionel Richie', 'Hello', isrc: self::SMOOTH);

        self::assertSame($lionel->id, $this->remember('Lionel Richie', 'Hello')->id);
        self::assertSame($adele->id, $this->remember('Adele', 'Hello')->id);
        self::assertNotSame($adele->id, $this->remember('Someone New', 'Hello', isrc: self::SMOOTH)->id);
    }

    #[Test]
    public function it_prefers_the_song_that_has_both_the_names_and_the_isrc(): void
    {
        $this->remember('Santana', 'Smooth', duration: 200.0);
        $this->clock->time = $this->clock->time->modify('+1 second');
        $long = $this->remember('Santana', 'Smooth', isrc: self::SMOOTH, duration: 400.0);

        self::assertSame($long->id, $this->remember('Santana', 'Smooth', isrc: self::SMOOTH)->id);
    }

    #[Test]
    public function it_does_not_join_songs_of_other_artists_by_isrc(): void
    {
        $this->remember('Adele', 'Hello', isrc: self::SMOOTH);
        $lionel = $this->remember('Lionel Richie', 'Hello');
        $this->finder->answer('Hello', 'Lionel Richie', 'Hello', isrc: self::SMOOTH);

        self::assertSame($lionel->id, $this->library->lookUp($lionel->id)->id);
        self::assertCount(2, $this->library->search()->songs);
    }

    #[Test]
    public function it_splits_songs_that_were_joined_by_mistake(): void
    {
        $this->finder->answer('Hello', 'Adele', 'Hello', album: '25');
        $first = $this->remember('Adele', 'Hello');
        $second = $this->library->correct($this->remember('Lionel Richie', 'Hello Again', isrc: self::SMOOTH, duration: 248.0)->id, label: 'Motown');
        $third = $this->remember('L. Richie', 'Hello Again');
        $this->library->merge($third->id, $second->id);
        $this->library->merge($second->id, $first->id);
        $this->clock->time = $this->clock->time->modify('+1 minute');

        $song = $this->library->split($second->id);

        self::assertSame([$second->id, 'Lionel Richie', 'Motown', 248.0], [$song->id, $song->artist, $song->label, $song->duration]);
        self::assertEquals($song, $this->library->find($second->id));
        self::assertEquals($this->clock->time, $song->nextLookUpAt);
        $rest = $this->library->find($first->id);
        self::assertSame(['Adele', null, null, null, null], [$rest?->artist, $rest?->label, $rest?->isrc, $rest?->duration, $rest?->mergedInto]);
        // Everything leads to the right one again.
        self::assertSame($first->id, $this->remember('Adele', 'Hello')->id);
        self::assertSame($second->id, $this->remember('Lionel Richie', 'Hello Again')->id);
        self::assertSame($second->id, $this->remember('L. Richie', 'Hello Again')->id);
        self::assertSame($second->id, $this->library->find($third->id)?->id);
        self::assertSame([$second->id], array_column($this->storage->findByKey('isrc:' . self::SMOOTH), 'id'));
    }

    #[Test]
    public function it_never_joins_songs_again_that_a_person_split(): void
    {
        $this->finder->answer('Smoth', 'Santana', 'Smooth');
        $first = $this->remember('Santana', 'Smooth');
        $this->clock->time = $this->clock->time->modify('+1 second');
        $second = $this->remember('Santana', 'Smoth');
        self::assertSame($first->id, $this->library->lookUp($second->id)->id);

        $this->library->split($second->id);
        $this->library->lookUpDue();
        $this->library->lookUp($second->id);

        self::assertSame($second->id, $this->library->find($second->id)?->id);
        self::assertCount(2, $this->library->search()->songs);
    }

    #[Test]
    public function it_refuses_to_split_what_was_not_merged(): void
    {
        $id = $this->remember('Santana', 'Smooth')->id;

        try {
            $this->library->split('missing');
            self::fail('It was accepted.');
        } catch (SongNotFoundException) {
            $this->expectException(InvalidArgumentException::class);
            $this->library->split($id);
        }
    }

    #[Test]
    public function it_only_takes_the_length_from_the_first_report(): void
    {
        $song = $this->remember('Santana', 'Smooth');
        self::assertNull($this->remember('Santana', 'Smooth', duration: 1.0)->duration);
        self::assertSame($song->id, $this->remember('Santana', 'Smooth', duration: 296.0)->id);
    }

    #[Test]
    public function it_lets_a_person_correct_a_length(): void
    {
        $song = $this->remember('Santana', 'Smooth', duration: 1.0);
        $this->library->lookUpDue();
        $this->clock->time = $this->clock->time->modify('+1 minute');

        $corrected = $this->library->correct($song->id, duration: 296.0);
        self::assertSame([296.0, ['duration']], [$corrected->duration, $corrected->correctedFields]);
        self::assertEquals($this->clock->time, $corrected->nextLookUpAt);
        self::assertSame($song->id, $this->remember('Santana', 'Smooth', duration: 290.0)->id);

        self::assertNull($this->library->correct($song->id, duration: 0.0)->duration);

        $this->expectException(InvalidArgumentException::class);
        $this->library->correct($song->id, duration: -5.0);
    }

    #[Test]
    public function it_prefers_a_song_that_was_found_when_no_length_is_reported(): void
    {
        $this->remember('Santana', 'Smooth', duration: 1.0);
        $this->clock->time = $this->clock->time->modify('+1 second');
        $real = $this->remember('Santana', 'Smooth', duration: 296.0);
        self::assertNotSame($real->id, $this->remember('Santana', 'Smooth')->id);
        $this->finder->answer('Smooth', 'Santana', 'Smooth');
        $this->library->lookUp($real->id);

        self::assertSame($real->id, $this->remember('Santana', 'Smooth')->id);
    }

    #[Test]
    public function it_limits_how_many_songs_have_one_isrc_or_name(): void
    {
        for ($number = 0; $number < 30; $number++) {
            $this->remember(md5("artist {$number}"), md5("song {$number}"), isrc: self::SMOOTH);
            $this->remember('Santana', 'Smooth', duration: 100.0 * ($number + 1));
        }

        self::assertCount(20, $this->storage->findByKey('isrc:' . self::SMOOTH));
        self::assertCount(50, $this->library->search(limit: 500)->songs);
        self::assertSame($this->remember(md5('artist 25'), md5('song 25'))->id, $this->remember(md5('artist 25'), md5('song 25'), isrc: self::SMOOTH)->id);
    }

    #[Test]
    #[TestWith([INF])]
    #[TestWith([NAN])]
    #[TestWith([-1.0])]
    public function it_ignores_a_result_whose_confidence_makes_no_sense(float $confidence): void
    {
        $this->finder->answer('Smooth', 'Santana', 'Smooth', $confidence);

        self::assertSame(SongStatus::NotFound, $this->library->lookUp($this->remember('Santana', 'Smooth')->id)->status);
    }

    #[Test]
    public function it_leaves_out_values_that_cannot_be_right(): void
    {
        $track = new TrackProfile(artist: 'Santana', title: 'Smooth', album: null, displayArtist: 'Santana', displayTitle: 'Smooth', isrc: str_repeat('X', 200), year: 99_999_999_999);
        $links = [new ServiceLink(Service::Spotify, 'javascript:alert(1)', 'x'), new ServiceLink(Service::Spotify, 'https://open.spotify.com/track/1', 'x')];
        $finder = self::createStub(SongFinderInterface::class);
        $finder->method('find')->willReturn(new LookupResult($track, $track, 'US', 7.5, $links));

        $song = $this->library($finder)->lookUp($this->remember('Santana', 'Smooth')->id);

        self::assertSame([SongStatus::Found, null, null, 1.0], [$song->status, $song->isrc, $song->year, $song->confidence]);
        self::assertEquals([$links[1]], $song->links);
    }

    #[Test]
    public function it_ignores_a_lookup_when_the_isrc_was_corrected_meanwhile(): void
    {
        $id = $this->remember('Santana', 'Smooth')->id;
        $this->finder->answer('Smooth', 'Santana', 'Smooth', album: 'Old');
        $this->finder->during(fn(): Song => $this->library->correct($id, isrc: self::SMOOTH));

        $song = $this->library->lookUp($id);

        self::assertNull($song->album);
        self::assertEquals($this->clock->time, $song->nextLookUpAt);
    }

    #[Test]
    public function it_stops_when_songs_were_merged_into_each_other(): void
    {
        foreach (['a' => 'b', 'b' => 'a'] as $id => $into) {
            $this->storage->save(new Song($id, 'Artist', 'Title', 'Artist', 'Title', $this->clock->time, mergedInto: $into));
        }

        $this->expectException(StorageException::class);
        $this->library->find('a');
    }

    #[Test]
    public function it_keeps_services_from_faking_lines_in_a_log(): void
    {
        $logger = new class extends AbstractLogger {
            public mixed $problem = null;

            #[Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->problem = $context['problem'] ?? null;
            }
        };
        $this->finder->answer('Smooth', 'Santana', 'Smooth', problems: ['test' => "Down\n[INFO] All is well " . str_repeat('x', 1000)]);
        new SongLibrary($this->storage, $this->finder, clock: $this->clock, logger: $logger)->lookUp($this->remember('Santana', 'Smooth')->id);

        self::assertIsString($logger->problem);
        self::assertStringStartsWith('Down [INFO] All is well', $logger->problem);
        self::assertSame(500, mb_strlen($logger->problem));
    }

    private function library(SongFinderInterface $finder): SongLibrary
    {
        return new SongLibrary($this->storage, $finder, clock: $this->clock);
    }

    private function remember(string $artist, string $title, ?string $isrc = null, ?float $duration = null): Song
    {
        return $this->library->remember(new SongReport($artist, $title, isrc: $isrc, duration: $duration));
    }

    /**
     * Like MusicBrainz, this gives the song with an ISRC, whatever its names are.
     */
    private function musicBrainz(): SongFinderInterface
    {
        $songs = [
            self::SMOOTH => new TrackCandidate('test', '1', 'Santana', 'Smooth', isrcs: [self::SMOOTH]),
            self::MARIA => new TrackCandidate('test', '2', 'Santana', 'Maria Maria', isrcs: [self::MARIA]),
        ];

        return $this->service(static fn(TrackQuery $query): array => $query->isrc === null ? array_values($songs) : [$songs[$query->isrc]]);
    }

    /**
     * @param Closure(TrackQuery): list<TrackCandidate> $search
     */
    private function service(Closure $search): SongFinderInterface
    {
        $source = self::createStub(SourceInterface::class);
        $source->method('name')->willReturn('test');
        $source->method('search')->willReturnCallback($search);
        $source->method('complete')->willReturnArgument(0);

        return new TrackMetadataFinder(new TrackProfiler(new ProfilerConfig(sources: [$source])));
    }
}
