<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Testing;

use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongStatus;
use AmpedRadio\SongLibrary\Storage\SongStorageInterface;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtistImageType;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Checks that a storage does what SongLibrary needs. Extend it in your own tests, which need PHPUnit:
 *
 *     final class MySongStorageTest extends SongStorageTestCase
 *     {
 *         protected function createStorage(): SongStorageInterface
 *         {
 *             return new MySongStorage();
 *         }
 *     }
 *
 * It cannot check that `lock()` keeps other processes out, so test that yourself.
 */
abstract class SongStorageTestCase extends TestCase
{
    protected SongStorageInterface $storage;

    #[Override]
    protected function setUp(): void
    {
        $this->storage = $this->createStorage();
    }

    #[Test]
    public function it_returns_exactly_what_was_saved(): void
    {
        $full = new Song(
            id: 'full',
            artist: 'Björk',
            title: "It's Oh So Quiet 🎵",
            originalArtist: 'BJÖRK',
            originalTitle: "IT'S OH SO QUIET 🎵",
            createdAt: $this->time('12:00:00.123'),
            status: SongStatus::Found,
            album: 'Post',
            label: 'One Little Independent',
            isrc: 'GBAAN9500045',
            genre: 'Alternative',
            year: 1995,
            duration: 218.456,
            links: [new ServiceLink(Service::Spotify, 'https://open.spotify.com/track/1', 'musicbrainz')],
            artwork: [new ArtworkLink('https://example.com/é/1.jpg', 600, 'itunes'), new ArtworkLink('https://example.com/2.jpg', null, 'itunes')],
            artistImages: [new ArtistImage(ArtistImageType::Logo, 'https://example.com/3.png', 'theaudiodb')],
            confidence: 0.987,
            misses: 2,
            lookedUpAt: $this->time('12:01:00.100'),
            nextLookUpAt: $this->time('13:00:00'),
            correctedFields: ['artist', 'title'],
            mergedInto: 'other',
            reportedAlbum: 'POST',
            reportedLabel: 'OLI',
            reportedIsrc: 'GBAAN9500046',
            failures: 3,
        );
        $empty = $this->song('empty');
        $this->storage->save($full);
        $this->storage->save($empty);

        self::assertEquals($full, $this->storage->find('full'));
        self::assertEquals($empty, $this->storage->find('empty'));
        self::assertNull($this->storage->find('missing'));
        self::assertNull($this->storage->find("a\xFF"));
        self::assertNull($this->storage->find("a\0"));
    }

    #[Test]
    public function it_replaces_a_song_with_the_same_id(): void
    {
        $this->storage->save($this->song('1', title: 'Old'));
        $this->storage->save($this->song('1', title: 'New'));

        self::assertSame('New', $this->storage->find('1')?->title);
        self::assertSame(['1'], $this->ids($this->storage->search('', null, 10, null)));
    }

    #[Test]
    public function it_finds_every_song_with_a_key(): void
    {
        foreach (['2', '1', '3'] as $id) {
            $this->storage->save($this->song($id));
        }

        $this->storage->addKey('names:a', '2');
        $this->storage->addKey('names:a', '1');
        $this->storage->addKey('names:a', '1');
        $this->storage->addKey('names:b', '3');

        self::assertSame(['1', '2'], $this->ids($this->storage->findByKey('names:a')));
        self::assertSame(['3'], $this->ids($this->storage->findByKey('names:b')));
        self::assertSame([], $this->storage->findByKey('names:A'));
    }

    #[Test]
    public function it_takes_a_key_away_from_one_song(): void
    {
        $this->storage->save($this->song('1'));
        $this->storage->save($this->song('2'));
        $this->storage->addKey('a', '1');
        $this->storage->addKey('a', '2');
        $this->storage->addKey('b', '1');

        $this->storage->removeKey('a', '1');
        $this->storage->removeKey('missing', '1');

        self::assertSame(['2'], $this->ids($this->storage->findByKey('a')));
        self::assertSame(['1'], $this->ids($this->storage->findByKey('b')));
    }

    #[Test]
    public function it_gives_all_keys_to_another_song(): void
    {
        $this->storage->save($this->song('1'));
        $this->storage->save($this->song('2'));
        $this->storage->addKey('both', '1');
        $this->storage->addKey('both', '2');
        $this->storage->addKey('one', '1');

        $this->storage->moveKeys('1', '2');

        self::assertSame(['2'], $this->ids($this->storage->findByKey('both')));
        self::assertSame(['2'], $this->ids($this->storage->findByKey('one')));
    }

    #[Test]
    public function it_finds_the_songs_that_were_merged_into_others(): void
    {
        foreach (['3' => '1', '2' => '1', '4' => '3'] as $id => $into) {
            $this->storage->save($this->song((string) $id)->mergedInto($into));
        }

        self::assertSame(['2', '3'], $this->ids($this->storage->findMerged(['1'])));
        self::assertSame(['2', '3', '4'], $this->ids($this->storage->findMerged(['3', '1'])));
        self::assertSame([], $this->storage->findMerged(['2']));
        self::assertSame([], $this->storage->findMerged([]));
    }

    #[Test]
    public function it_gives_the_song_that_has_been_due_the_longest(): void
    {
        $this->storage->save($this->song('1', next: '12:00:02'));
        $this->storage->save($this->song('2', next: '12:00:01.500'));
        $this->storage->save($this->song('3'));

        self::assertNull($this->storage->due($this->time('12:00:01.499')));
        self::assertSame('2', $this->storage->due($this->time('12:00:01.500'))?->id);
        self::assertSame('2', $this->storage->due($this->time('12:00:03'))?->id);
    }

    #[Test]
    public function it_searches_for_words(): void
    {
        $this->storage->save($this->song('1', 'Björk', "It's Oh So Quiet"));
        $this->storage->save($this->song('2', 'AC/DC', '100% Rock_n_Roll!'));
        $this->storage->save($this->song('3', 'Björk', 'Army of Me')->mergedInto('1'));

        self::assertSame(['2', '1'], $this->ids($this->storage->search('', null, 10, null)));
        self::assertSame(['1'], $this->ids($this->storage->search('quiet bjork', null, 10, null)));
        self::assertSame(['2'], $this->ids($this->storage->search('ac dc', null, 10, null)));
        self::assertSame([], $this->storage->search('%', null, 10, null));
        self::assertSame([], $this->storage->search('b_ork', null, 10, null));
        self::assertSame([], $this->storage->search('army', null, 10, null));
    }

    #[Test]
    public function it_searches_by_status_and_in_pages(): void
    {
        $this->storage->save($this->song('1'));
        $this->storage->save($this->song('2', status: SongStatus::NotFound));
        $this->storage->save($this->song('3', status: SongStatus::NotFound));
        $this->storage->save($this->song('4', status: SongStatus::NotFound));

        self::assertSame(['4', '3'], $this->ids($this->storage->search('', SongStatus::NotFound, 2, null)));
        self::assertSame(['2'], $this->ids($this->storage->search('', SongStatus::NotFound, 2, '3')));
        self::assertSame(['1'], $this->ids($this->storage->search('', SongStatus::New, 2, null)));
    }

    #[Test]
    public function it_returns_what_locked_work_returns(): void
    {
        $song = $this->song('1');

        self::assertSame($song, $this->storage->lock(static fn(): Song => $song));
    }

    #[Test]
    public function it_keeps_nothing_of_locked_work_that_fails(): void
    {
        $this->storage->save($this->song('1', title: 'Before'));

        try {
            $this->storage->lock(function (): never {
                $this->storage->save($this->song('1', title: 'After'));
                $this->storage->addKey('a', '1');

                throw new RuntimeException('Failed on purpose.');
            });
        } catch (RuntimeException $exception) {
            self::assertSame('Failed on purpose.', $exception->getMessage());
        }

        self::assertSame('Before', $this->storage->find('1')?->title);
        self::assertSame([], $this->storage->findByKey('a'));
    }

    /**
     * A new, empty storage.
     */
    abstract protected function createStorage(): SongStorageInterface;

    private function song(string $id, string $artist = 'Artist', string $title = 'Title', SongStatus $status = SongStatus::New, ?string $next = null): Song
    {
        return new Song(
            id: $id,
            artist: $artist,
            title: $title,
            originalArtist: $artist,
            originalTitle: $title,
            createdAt: $this->time('12:00:00'),
            status: $status,
            nextLookUpAt: $next === null ? null : $this->time($next),
        );
    }

    /**
     * @param list<Song> $songs
     *
     * @return list<string>
     */
    private function ids(array $songs): array
    {
        return array_map(static fn(Song $song): string => $song->id, $songs);
    }

    private function time(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-27 {$time} UTC");
    }
}
