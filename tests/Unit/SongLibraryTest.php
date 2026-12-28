<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit;

use AmpedRadio\SongLibrary\Config\LibraryConfig;
use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use AmpedRadio\SongLibrary\Exception\SongNotFoundException;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\Song\SongStatus;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\MemorySongStorage;
use AmpedRadio\SongLibrary\Tests\FakeClock;
use AmpedRadio\SongLibrary\Tests\FakeFinder;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SongLibraryTest extends TestCase
{
    private FakeFinder $finder;

    private FakeClock $clock;

    private SongLibrary $library;

    #[Override]
    protected function setUp(): void
    {
        $this->finder = new FakeFinder();
        $this->clock = new FakeClock('2026-12-27 12:00:00 UTC');
        $this->library = $this->library();
    }

    #[Test]
    public function it_looks_a_song_up_once(): void
    {
        $this->finder->answer('SMOOTH', 'Santana feat. Rob Thomas', 'Smooth', album: 'Supernatural');
        $song = $this->remember('SANTANA', 'SMOOTH');

        self::assertSame(SongStatus::New, $song->status);
        self::assertSame('SMOOTH', $song->title);
        self::assertCount(1, $this->library->lookUpDue());

        $again = $this->remember('Santana', 'Smooth');

        self::assertSame($song->id, $again->id);
        self::assertSame(SongStatus::Found, $again->status);
        self::assertSame(['Santana feat. Rob Thomas', 'Smooth', 'Supernatural'], [$again->artist, $again->title, $again->album]);
        self::assertSame(['SANTANA', 'SMOOTH'], [$again->originalArtist, $again->originalTitle]);
        self::assertSame([], $this->library->lookUpDue());
        self::assertSame(['SMOOTH'], $this->finder->lookedUp);
    }

    #[Test]
    public function it_fills_in_details_that_were_missing(): void
    {
        $first = $this->remember('Santana', 'Smooth');
        $second = $this->library->remember(new SongReport('Santana', 'Smooth', 'Supernatural', 'Arista', 'USAR19900301', 294.0));
        $third = $this->library->remember(new SongReport('Santana', 'Smooth', 'Another', 'Another', duration: 290.0));

        self::assertSame($first->id, $second->id);
        self::assertSame(['Supernatural', 'Arista'], [$second->album, $second->label]);
        // One wrong value would mix songs up for every station.
        self::assertSame([null, null], [$second->isrc, $second->duration]);
        self::assertEquals($second, $third);
    }

    #[Test]
    public function it_keeps_versions_and_clearly_different_lengths_apart(): void
    {
        $long = $this->remember('Iron Butterfly', 'In-A-Gadda-Da-Vida', duration: 1025.0);
        $this->clock->time = $this->clock->time->modify('+1 second');
        $short = $this->remember('Iron Butterfly', 'In-A-Gadda-Da-Vida', duration: 172.0);
        $live = $this->remember('Iron Butterfly', 'In-A-Gadda-Da-Vida (Live)', duration: 1025.0);

        self::assertCount(3, array_unique([$long->id, $short->id, $live->id]));
        self::assertSame($long->id, $this->remember('Iron Butterfly', 'In-A-Gadda-Da-Vida', duration: 1000.0)->id);
        self::assertSame($short->id, $this->remember('Iron Butterfly', 'In-A-Gadda-Da-Vida', duration: 180.0)->id);
        self::assertSame($long->id, $this->remember('Iron Butterfly', 'In-A-Gadda-Da-Vida')->id);
    }

    #[Test]
    public function it_recognizes_an_isrc_when_the_names_agree(): void
    {
        $song = $this->remember('Beyoncé', 'Halo', isrc: 'USSM10804556');
        $misspelled = $this->remember('Beyoncee', 'Halo', isrc: 'USSM10804556');
        $otherArtist = $this->remember('Someone', 'Halo', isrc: 'USSM10804556');
        $wrongCode = $this->remember('Beyoncé', 'Irreplaceable', isrc: 'USSM10804556');

        self::assertSame($song->id, $misspelled->id);
        self::assertNotSame($song->id, $wrongCode->id);
        self::assertNotSame($song->id, $otherArtist->id);
        // An ISRC does not give the song another name.
        self::assertNotSame($song->id, $this->remember('Beyoncee', 'Halo')->id);
    }

    #[Test]
    public function it_waits_longer_after_every_time_nothing_is_found(): void
    {
        $song = $this->remember('Local Band', 'Demo Tape');
        $waits = [];

        for ($try = 0; $try < 6; $try++) {
            [$song] = $this->library->lookUpDue();
            self::assertSame(SongStatus::NotFound, $song->status);
            $waits[] = $this->daysUntilNext($song);
            $this->clock->time = $this->clock->time->modify('+' . array_last($waits) . ' days -1 second');
            self::assertSame([], $this->library->lookUpDue());
            $this->clock->time = $this->clock->time->modify('+1 second');
        }

        self::assertSame([1, 4, 16, 64, 90, 90], $waits);
        self::assertSame(6, $song->misses);
    }

    #[Test]
    public function it_tries_again_soon_when_a_service_was_down(): void
    {
        $this->remember('Santana', 'Smooth');
        $this->finder->fail('Smooth');
        [$song] = $this->library->lookUpDue();

        self::assertSame(SongStatus::New, $song->status);
        self::assertSame(0, $song->misses);
        self::assertEquals($this->clock->time->modify('+1 hour'), $song->nextLookUpAt);

        $this->clock->time = $this->clock->time->modify('+1 hour');
        [$song] = $this->library->lookUpDue();

        self::assertEquals($this->clock->time->modify('+2 hours'), $song->nextLookUpAt);
    }

    #[Test]
    public function it_refreshes_links_and_keeps_them_when_a_service_is_down(): void
    {
        $spotify = new ServiceLink(Service::Spotify, 'https://open.spotify.com/track/1', 'musicbrainz');
        $apple = new ServiceLink(Service::AppleMusic, 'https://music.apple.com/us/song/1', 'itunes');
        $newApple = new ServiceLink(Service::AppleMusic, 'https://music.apple.com/us/song/2', 'itunes');
        $this->remember('Santana', 'Smooth');
        $this->finder->answer('Smooth', 'Santana', 'Smooth', links: [$spotify, $apple]);
        [$song] = $this->library->lookUpDue();
        self::assertSame(30, $this->daysUntilNext($song));

        $this->finder->answer('Smooth', 'Santana', 'Smooth', links: [$newApple], problems: ['musicbrainz' => 'It is down.']);
        self::assertEquals([$newApple, $spotify], $this->library->lookUp($song->id)->links);

        $this->finder->answer('Smooth', 'Santana', 'Smooth', links: [$newApple]);
        self::assertEquals([$newApple], $this->library->lookUp($song->id)->links);

        // It was found before, so it is not unknown when it cannot be found for once.
        $this->finder->forget('Smooth');
        $song = $this->library->lookUp($song->id);
        self::assertSame(SongStatus::Found, $song->status);
        self::assertEquals([$newApple], $song->links);
    }

    #[Test]
    public function it_refreshes_sooner_for_a_service_that_asks_for_it(): void
    {
        $this->library = $this->library(new LibraryConfig(refreshAfterDaysBySource: ['itunes' => 2]));
        $this->remember('Santana', 'Smooth');
        $this->remember('Santana', 'Maria Maria');
        $this->finder->answer('Smooth', 'Santana', 'Smooth', artwork: [new ArtworkLink('https://example.com/1.jpg', 600, 'itunes')]);
        $this->finder->answer('Maria Maria', 'Santana', 'Maria Maria');

        self::assertEqualsCanonicalizing([2, 30], array_map($this->daysUntilNext(...), $this->library->lookUpDue()));
    }

    #[Test]
    public function it_joins_two_spellings_that_turn_out_to_be_one_song(): void
    {
        $first = $this->remember('Santanna', 'Smoth');
        $this->clock->time = $this->clock->time->modify('+1 second');
        $second = $this->remember('Santana', 'Smooth', duration: 294.0);
        $this->finder->answer('Smoth', 'Santana', 'Smooth', confidence: 0.96);
        $this->finder->answer('Smooth', 'Santana', 'Smooth');
        $this->library->lookUpDue();

        $song = $this->library->find($second->id);
        self::assertSame($first->id, $song?->id);
        self::assertSame(294.0, $song->duration);
        self::assertSame(SongStatus::Found, $song->status);
        self::assertSame($first->id, $this->remember('Santana', 'Smooth')->id);
        self::assertSame($first->id, $this->remember('Santanna', 'Smoth')->id);
        self::assertCount(1, $this->library->search()->songs);
    }

    #[Test]
    public function it_does_not_join_songs_when_the_match_is_unsure(): void
    {
        $this->remember('Santanna', 'Smoth');
        $song = $this->remember('Santana', 'Smooth');
        $this->finder->answer('Smoth', 'Santana', 'Smooth', confidence: 0.85);
        $this->finder->answer('Smooth', 'Santana', 'Smooth');
        $this->library->lookUpDue();

        self::assertCount(2, $this->library->search()->songs);
        self::assertSame($song->id, $this->remember('Santana', 'Smooth')->id);
    }

    #[Test]
    public function it_never_joins_different_versions_by_isrc(): void
    {
        $this->remember('Santana', 'Smooth');
        $this->remember('Santana', 'Smooth (Live)');
        $this->finder->answer('Smooth', 'Santana', 'Smooth', isrc: 'USAR19900301');
        $this->finder->answer('Smooth (Live)', 'Santana', 'Smooth (Live)', isrc: 'USAR19900301');
        $this->library->lookUpDue();

        self::assertCount(2, $this->library->search()->songs);
    }

    #[Test]
    public function it_looks_a_corrected_song_up_again(): void
    {
        $this->finder->answer('Track 01', 'Wrong Band', 'Track One', album: 'Wrong', isrc: 'USAR19900301');
        $this->finder->answer('Smooth', 'Santana', 'SMOOTH', album: 'Supernatural');
        $id = $this->remember('Unknown', 'Track 01')->id;
        $this->library->lookUpDue();

        $song = $this->library->correct($id, artist: 'Santana', title: 'Smooth');

        self::assertSame(SongStatus::New, $song->status);
        self::assertSame([null, null], [$song->album, $song->isrc]);

        [$song] = $this->library->lookUpDue();

        self::assertSame($id, $song->id);
        self::assertSame('Supernatural', $song->album);
        // What a person typed stays.
        self::assertSame('Smooth', $song->title);
        self::assertSame($id, $this->remember('Unknown', 'Track 01')->id);
        self::assertSame($id, $this->remember('Santana', 'Smooth')->id);
        // The song it was mistaken for is its own song again.
        self::assertNotSame($id, $this->remember('Wrong Band', 'Track One', isrc: 'USAR19900301')->id);
    }

    #[Test]
    public function it_keeps_what_was_found_when_a_correction_is_about_the_same_song(): void
    {
        $this->finder->answer('dna', 'Kendrick Lamar', 'Dna', album: 'DAMN.');
        $id = $this->remember('kendrick', 'dna')->id;
        $this->library->lookUpDue();

        $song = $this->library->correct($id, title: 'DNA.');

        self::assertSame(['Kendrick Lamar', 'DNA.', 'DAMN.', SongStatus::Found], [$song->artist, $song->title, $song->album, $song->status]);
    }

    #[Test]
    public function it_joins_a_corrected_song_with_the_one_that_was_there(): void
    {
        $right = $this->remember('Santana', 'Smooth', isrc: 'USAR19900301');
        $this->library->correct($right->id, title: 'Smooth', album: 'Old');
        $this->clock->time = $this->clock->time->modify('+1 second');
        $wrong = $this->remember('Santanna', 'Smoth');

        $song = $this->library->correct($wrong->id, 'Santana', 'Smooth', album: 'Supernatural');

        self::assertSame($right->id, $song->id);
        self::assertSame(['Supernatural', 'USAR19900301'], [$song->album, $song->isrc]);
        self::assertEquals($song, $this->library->find($wrong->id));
        self::assertSame($right->id, $this->remember('Santanna', 'Smoth')->id);
    }

    #[Test]
    public function it_removes_a_wrong_isrc(): void
    {
        $song = $this->remember('Santana', 'Smooth', isrc: 'USAR19900301');
        $corrected = $this->library->correct($song->id, isrc: '');

        self::assertNull($corrected->isrc);
        // A station that keeps sending it does not bring it back.
        self::assertNull($this->remember('Santana', 'Smooth', isrc: 'USAR19900301')->isrc);
        self::assertNotSame($song->id, $this->remember('Someone', 'Smooth', isrc: 'USAR19900301')->id);
    }

    #[Test]
    public function it_ignores_a_lookup_when_the_song_was_corrected_meanwhile(): void
    {
        $id = $this->remember('Unknown', 'Track 01')->id;
        $this->finder->answer('Track 01', 'Wrong Band', 'Track One');
        $this->finder->during(fn(): Song => $this->library->correct($id, 'Santana', 'Smooth'));

        $song = $this->library->lookUp($id);

        self::assertSame(['Santana', 'Smooth', SongStatus::New], [$song->artist, $song->title, $song->status]);
        self::assertEquals($this->clock->time, $song->nextLookUpAt);
    }

    #[Test]
    public function it_leaves_a_song_alone_while_it_is_looked_up(): void
    {
        $this->remember('Santana', 'Smooth');
        $others = null;
        $this->finder->during(function () use (&$others): void {
            $others = $this->library->lookUpDue();
        });
        $this->library->lookUpDue();

        self::assertSame([], $others);
    }

    #[Test]
    public function it_merges_songs_by_hand(): void
    {
        $first = $this->remember('Prince', 'Kiss', duration: 226.0);
        $second = $this->remember('Prince & The Revolution', 'Kiss');
        $third = $this->remember('Prince and Friends', 'Kiss');

        $this->library->merge($first->id, $second->id);
        $song = $this->library->merge($second->id, $third->id);

        self::assertSame(226.0, $song->duration);
        self::assertSame($third->id, $this->library->find($first->id)?->id);
        self::assertSame($third->id, $this->remember('Prince', 'Kiss')->id);

        $this->expectException(InvalidArgumentException::class);
        $this->library->merge($first->id, $third->id);
    }

    #[Test]
    public function it_looks_up_no_more_than_the_limit(): void
    {
        foreach (range(1, 5) as $number) {
            $this->remember('Artist', "Song {$number}");
        }

        self::assertCount(2, $this->library->lookUpDue(limit: 2));
        self::assertCount(3, $this->library->lookUpDue());
    }

    #[Test]
    public function it_searches_in_pages(): void
    {
        foreach (range(1, 5) as $number) {
            $this->clock->time = $this->clock->time->modify('+1 second');
            $this->remember('Artist', "Song {$number}");
        }

        $first = $this->library->search('ARTIST', limit: 3);
        $last = $this->library->search('ARTIST', limit: 3, olderThan: $first->next);

        self::assertSame(['Song 5', 'Song 4', 'Song 3'], array_column($first->songs, 'title'));
        self::assertSame(['Song 2', 'Song 1'], array_column($last->songs, 'title'));
        self::assertNull($last->next);
        self::assertCount(1, $this->library->search('song 4')->songs);
        self::assertSame([], $this->library->search(status: SongStatus::Found)->songs);
    }

    #[Test]
    public function it_gives_every_id_that_leads_to_the_songs_it_finds(): void
    {
        $first = $this->remember('Prince', 'Kiss');
        $second = $this->remember('Prince & The Revolution', 'Kiss');
        $third = $this->remember('Prins', 'Kis');
        $this->clock->time = $this->clock->time->modify('+1 second');
        $other = $this->remember('Prins', 'Purple Rain');
        $this->library->merge($first->id, $second->id);
        $this->library->merge($second->id, $third->id);
        $this->library->correct($third->id, artist: 'Prince', title: 'Kiss');

        self::assertSame([$third->id, $second->id, $first->id], $this->library->searchIds('PRINCE kiss'));
        self::assertSame([$other->id], $this->library->searchIds('purple'));
        self::assertSame([], $this->library->searchIds('missing'));
        self::assertSame([$other->id], $this->library->searchIds('p', limit: 1));
    }

    #[Test]
    #[TestWith([0])]
    #[TestWith([501])]
    public function it_refuses_a_limit_that_makes_no_sense(int $limit): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->library->search(limit: $limit);
    }

    #[Test]
    public function it_refuses_corrections_that_make_no_sense(): void
    {
        $id = $this->remember('Santana', 'Smooth')->id;
        $messages = [];

        foreach ([['title' => ' '], ['artist' => ''], ['isrc' => 'nonsense']] as $values) {
            try {
                $this->library->correct($id, ...$values);
            } catch (InvalidArgumentException $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        self::assertSame(['The title is empty.', 'The artist is empty.', 'The ISRC is not valid.'], $messages);
    }

    #[Test]
    public function it_says_when_there_is_no_such_song(): void
    {
        self::assertNull($this->library->find('missing'));
        $this->expectException(SongNotFoundException::class);
        $this->expectExceptionMessageIs('There is no song with this ID.');

        $this->library->correct('missing', title: 'Smooth');
    }

    private function library(LibraryConfig $config = new LibraryConfig()): SongLibrary
    {
        return new SongLibrary(new MemorySongStorage(), $this->finder, $config, $this->clock);
    }

    private function remember(string $artist, string $title, ?string $isrc = null, ?float $duration = null): Song
    {
        return $this->library->remember(new SongReport($artist, $title, isrc: $isrc, duration: $duration));
    }

    private function daysUntilNext(Song $song): int
    {
        self::assertNotNull($song->nextLookUpAt);

        return intdiv($song->nextLookUpAt->getTimestamp() - $this->clock->time->getTimestamp(), 86_400);
    }
}
