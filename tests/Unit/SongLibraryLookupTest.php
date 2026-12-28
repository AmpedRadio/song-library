<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit;

use AmpedRadio\SongLibrary\Config\LibraryConfig;
use AmpedRadio\SongLibrary\Lookup\TrackMetadataFinder;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongKey;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\Song\SongStatus;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\MemorySongStorage;
use AmpedRadio\SongLibrary\Tests\FakeClock;
use AmpedRadio\SongLibrary\Tests\FakeFinder;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtistImageType;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\TrackProfiler;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use Stringable;

/**
 * What later lookups, failures and joined songs do to what is known.
 */
final class SongLibraryLookupTest extends TestCase
{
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
        $this->library = new SongLibrary($this->storage, $this->finder, clock: $this->clock);
    }

    #[Test]
    public function it_does_not_let_an_unsure_match_confirm_itself(): void
    {
        $tribute = new TrackCandidate('test', '1', 'Santana Tribute', 'Smooth', album: 'Covers', isrcs: ['USAR19900001']);
        $source = self::createStub(SourceInterface::class);
        $source->method('name')->willReturn('test');
        $source->method('search')->willReturn([$tribute]);
        $source->method('complete')->willReturnArgument(0);
        $library = new SongLibrary($this->storage, new TrackMetadataFinder(new TrackProfiler(new ProfilerConfig(sources: [$source]))), clock: $this->clock);
        $library->remember(new SongReport('Santana Trio', 'Smooth'));

        [$first] = $library->lookUpDue();
        $this->clock->time = $this->clock->time->modify('+31 days');
        [$second] = $library->lookUpDue();

        self::assertSame('USAR19900001', $first->isrc);
        self::assertLessThan(0.95, $first->confidence);
        self::assertSame($first->confidence, $second->confidence);
    }

    #[Test]
    public function it_looks_up_an_isrc_that_is_reported_later(): void
    {
        $this->finder->answer('Smooth', 'Santana', 'Smooth', confidence: 0.85, isrc: 'USAR19900001');
        $id = $this->remember('Santana', 'Smooth')->id;
        $this->library->lookUpDue();
        self::assertSame([], $this->storage->findByKey('isrc:USAR19900001'));

        $song = $this->remember('Santana', 'Smooth', isrc: 'USAR19900301');

        self::assertSame($id, $song->id);
        self::assertSame(['USAR19900001', 'USAR19900301'], [$song->isrc, $song->isrcToLookUp()]);
        self::assertSame([], $this->storage->findByKey('isrc:USAR19900001'));
        self::assertCount(1, $this->storage->findByKey('isrc:USAR19900301'));
    }

    #[Test]
    public function it_forgets_a_wrong_match_when_a_better_one_is_found(): void
    {
        $this->finder->answer('Smoth', 'Wrong Band', 'Another Song', album: 'Wrong', isrc: 'USAR19900001', artwork: [new ArtworkLink('https://example.com/wrong.jpg', 600, 'itunes')]);
        $id = $this->remember('Santana', 'Smoth')->id;
        $this->library->lookUpDue();
        $this->finder->answer('Smoth', 'Santana', 'Smooth', problems: ['itunes' => 'It is down.']);

        $song = $this->library->lookUp($id);

        self::assertSame(['Smooth', null, null, []], [$song->title, $song->album, $song->isrc, $song->artwork]);
        self::assertNotSame($id, $this->remember('Wrong Band', 'Another Song', isrc: 'USAR19900001')->id);
        self::assertSame($id, $this->remember('Santana', 'Smooth')->id);
        self::assertSame($id, $this->remember('Santana', 'Smoth')->id);
    }

    #[Test]
    public function it_waits_an_hour_after_the_first_failure_and_never_more_than_a_day(): void
    {
        $this->finder->answer('Smooth', 'Santana', 'Smooth');
        $this->remember('Santana', 'Smooth');
        $this->library->lookUpDue();
        $this->clock->time = $this->clock->time->modify('+30 days');
        $this->finder->fail('Smooth');

        self::assertSame([1, 2, 4, 8, 16, 24, 24], array_map(fn(): int => $this->hoursUntilNext(), range(1, 7)));

        $this->finder->answer('Smooth', 'Santana', 'Smooth');
        self::assertSame(720, $this->hoursUntilNext());
        $this->finder->answer('Smooth', 'Santana', 'Smooth', problems: ['itunes' => 'It is down.']);
        self::assertSame([1, 2], array_map(fn(): int => $this->hoursUntilNext(), range(1, 2)));
        // An answer, even that there is nothing, ends the row of failures.
        $this->finder->forget('Smooth');
        self::assertSame(720, $this->hoursUntilNext());
        $this->finder->fail('Smooth');
        self::assertSame(1, $this->hoursUntilNext());
    }

    #[Test]
    public function it_goes_on_when_one_lookup_goes_wrong(): void
    {
        $logger = $this->logger();
        $library = new SongLibrary($this->storage, $this->finder, clock: $this->clock, logger: $logger);
        $this->remember('Artist', 'One');
        $this->remember('Artist', 'Two');
        $this->finder->during(static fn(): never => throw new RuntimeException('It broke.'));
        $songs = $library->lookUpDue();

        self::assertCount(2, $songs);
        self::assertSame([SongStatus::New, SongStatus::NotFound], array_map(static fn(Song $song): SongStatus => $song->status, $songs));
        self::assertEquals($this->clock->time->modify('+1 hour'), $songs[0]->nextLookUpAt);
        self::assertSame([[LogLevel::ERROR, $songs[0]->id]], $logger->lines);
    }

    #[Test]
    public function it_logs_which_service_could_not_answer(): void
    {
        $logger = $this->logger();
        $library = new SongLibrary($this->storage, $this->finder, clock: $this->clock, logger: $logger);
        $this->finder->fail('One');
        $song = $library->lookUp($this->remember('Artist', 'One')->id);

        self::assertSame([[LogLevel::WARNING, $song->id]], $logger->lines);
    }

    #[Test]
    public function it_looks_a_song_up_again_with_a_corrected_isrc(): void
    {
        $song = $this->remember('Santana', 'Smooth');
        $this->library->lookUpDue();
        $this->clock->time = $this->clock->time->modify('+1 minute');

        $corrected = $this->library->correct($song->id, isrc: 'USAR19900301');
        self::assertEquals($this->clock->time, $corrected->nextLookUpAt);
        self::assertSame('USAR19900301', $corrected->isrcToLookUp());

        $this->library->lookUpDue();
        $again = $this->library->correct($song->id, isrc: 'USAR19900301');
        self::assertGreaterThan($this->clock->time, $again->nextLookUpAt);
    }

    #[Test]
    public function it_ignores_case_in_the_names_of_services(): void
    {
        $library = new SongLibrary($this->storage, $this->finder, new LibraryConfig(refreshAfterDaysBySource: ['iTunes' => 2]), $this->clock);
        $this->finder->answer('Smooth', 'Santana', 'Smooth', artwork: [new ArtworkLink('https://example.com/1.jpg', 600, 'itunes')]);

        self::assertEquals($this->clock->time->modify('+2 days'), $library->lookUp($this->remember('Santana', 'Smooth')->id)->nextLookUpAt);
    }

    #[Test]
    public function it_keeps_pictures_when_the_service_for_them_is_down(): void
    {
        $artwork = [new ArtworkLink('https://example.com/1.jpg', 600, 'itunes')];
        $this->finder->answer('Smooth', 'Santana', 'Smooth', artwork: $artwork, artistImages: [new ArtistImage(ArtistImageType::Logo, 'https://example.com/2.png', 'theaudiodb')]);
        $id = $this->remember('Santana', 'Smooth')->id;
        $this->library->lookUp($id);

        $this->finder->answer('Smooth', 'Santana', 'Smooth', problems: ['itunes' => 'It is down.']);
        $song = $this->library->lookUp($id);
        self::assertEquals($artwork, $song->artwork);
        self::assertCount(1, $song->artistImages);

        $this->finder->answer('Smooth', 'Santana', 'Smooth');
        $song = $this->library->lookUp($id);
        self::assertSame([[], []], [$song->artwork, $song->artistImages]);
    }

    #[Test]
    public function it_counts_misses_from_zero_after_a_song_was_found(): void
    {
        $id = $this->remember('Santana', 'Smooth')->id;
        self::assertSame(1, $this->library->lookUp($id)->misses);

        $this->finder->answer('Smooth', 'Santana', 'Smooth');
        self::assertSame(0, $this->library->lookUp($id)->misses);

        // A song that was found once is refreshed as usual when it is missing for a while.
        $this->finder->forget('Smooth');
        self::assertEquals($this->clock->time->modify('+30 days'), $this->library->lookUp($id)->nextLookUpAt);
    }

    #[Test]
    public function it_ignores_a_lookup_when_the_song_was_merged_meanwhile(): void
    {
        $this->finder->answer('Smooth', 'Santana', 'Smooth', album: 'Supernatural');
        $first = $this->remember('Santana', 'Smooth');
        $second = $this->remember('Santana', 'Smooth', duration: 294.0);
        $other = $this->remember('Santana', 'Smooth', duration: 600.0);
        self::assertSame($first->id, $second->id);
        $this->finder->during(fn(): Song => $this->library->merge($first->id, $other->id));

        $song = $this->library->lookUp($first->id);

        self::assertSame([$other->id, SongStatus::New, null], [$song->id, $song->status, $song->album]);
    }

    #[Test]
    public function it_prefers_the_song_with_the_closest_length(): void
    {
        $short = $this->remember('Santana', 'Smooth', duration: 200.0);
        $long = $this->remember('Santana', 'Smooth', duration: 280.0);
        $unknown = new Song('unknown', 'Santana', 'Smooth', 'Santana', 'Smooth', $this->clock->time);
        $this->storage->save($unknown);
        $this->storage->addKey(SongKey::forSong($short), $unknown->id);

        self::assertSame($short->id, $this->remember('Santana', 'Smooth', duration: 230.0)->id);
        self::assertSame($long->id, $this->remember('Santana', 'Smooth', duration: 250.0)->id);
        self::assertSame('unknown', $this->remember('Santana', 'Smooth', duration: 500.0)->id);
    }

    #[Test]
    public function it_prefers_a_known_length_to_an_unknown_one(): void
    {
        $jingle = $this->remember('Santana', 'Smooth', duration: 40.0);
        $unknown = new Song('0-unknown', 'Santana', 'Smooth', 'Santana', 'Smooth', $this->clock->time);
        $this->storage->save($unknown);
        $this->storage->addKey(SongKey::forSong($jingle), $unknown->id);

        self::assertSame($jingle->id, $this->remember('Santana', 'Smooth', duration: 15.0)->id);
    }

    #[Test]
    public function it_does_not_join_songs_with_clearly_different_lengths(): void
    {
        $this->finder->answer('Smoth', 'Santana', 'Smooth');
        $this->remember('Santana', 'Smooth', duration: 200.0);
        $this->remember('Santana', 'Smoth', duration: 400.0);
        $this->library->lookUpDue();

        self::assertCount(2, $this->library->search()->songs);
    }

    #[Test]
    public function it_keeps_the_song_that_a_person_corrected_when_two_are_joined(): void
    {
        $old = $this->remember('Santana', 'Smoth');
        $this->clock->time = $this->clock->time->modify('+1 second');
        $corrected = $this->library->correct($this->remember('Santana', 'Smooth')->id, album: 'Supernatural');
        $this->finder->answer('Smoth', 'Santana', 'Smooth', album: 'Another');

        $song = $this->library->lookUp($old->id);

        self::assertSame([$corrected->id, 'Supernatural'], [$song->id, $song->album]);
    }

    #[Test]
    public function it_does_not_join_two_songs_that_people_corrected(): void
    {
        $first = $this->library->correct($this->remember('Santana', 'Smoth')->id, album: 'One');
        $this->library->correct($this->remember('Santana', 'Smooth')->id, album: 'Two');
        $this->finder->answer('Smoth', 'Santana', 'Smooth');

        self::assertSame($first->id, $this->library->lookUp($first->id)->id);
        self::assertCount(2, $this->library->search()->songs);
    }

    #[Test]
    public function it_confirms_the_title_when_the_artist_is_corrected(): void
    {
        $song = $this->library->correct($this->remember('Santanna', 'Smooth')->id, artist: 'Santana');

        self::assertEqualsCanonicalizing(['artist', 'title'], $song->correctedFields);
    }

    #[Test]
    public function it_keeps_the_corrections_of_both_songs_when_they_are_merged(): void
    {
        $first = $this->library->correct($this->remember('Santana', 'Smooth')->id, album: 'Right');
        $second = $this->library->correct($this->remember('Santana', 'Other')->id, album: 'Wrong', label: 'Arista');

        $song = $this->library->merge($second->id, $first->id);

        self::assertSame(['Right', 'Arista'], [$song->album, $song->label]);
        self::assertSame(['album', 'label'], $song->correctedFields);
    }

    #[Test]
    public function it_keeps_what_was_reported_about_both_songs_when_they_are_merged(): void
    {
        $first = $this->remember('Santana', 'Smooth');
        $second = $this->remember('Santana', 'Other', isrc: 'USAR19900301');

        self::assertSame('USAR19900301', $this->library->merge($second->id, $first->id)->isrcToLookUp());
    }

    #[Test]
    public function it_uses_the_first_eight_words_of_a_search(): void
    {
        $this->remember('A B C D', 'E F G H');

        self::assertCount(1, $this->library->search('a b c d e f g h missing')->songs);
        self::assertCount(0, $this->library->search('a a a a a a a a missing')->songs);
    }

    private function remember(string $artist, string $title, ?string $isrc = null, ?float $duration = null): Song
    {
        return $this->library->remember(new SongReport($artist, $title, isrc: $isrc, duration: $duration));
    }

    /**
     * Looks the only song up when it is due, and says how long it waits after that.
     *
     * @phpstan-impure
     */
    private function hoursUntilNext(): int
    {
        [$song] = $this->library->lookUpDue();
        $now = $this->clock->time;
        $this->clock->time = $song->nextLookUpAt ?? $now;

        return intdiv($this->clock->time->getTimestamp() - $now->getTimestamp(), 3600);
    }

    /**
     * @return LoggerInterface&object{lines: list<array{mixed, mixed}>}
     */
    private function logger(): LoggerInterface
    {
        return new class extends AbstractLogger {
            /** @var list<array{mixed, mixed}> The level, and the ID of the song. */
            public array $lines = [];

            #[Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->lines[] = [$level, $context['song'] ?? null];
            }
        };
    }
}
