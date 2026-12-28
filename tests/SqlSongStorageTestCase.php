<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests;

use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use AmpedRadio\SongLibrary\Exception\StorageException;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\Song\SongStatus;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\SongStorageInterface;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use AmpedRadio\SongLibrary\Testing\SongStorageTestCase;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * What has to work in every kind of database.
 */
abstract class SqlSongStorageTestCase extends SongStorageTestCase
{
    private const int PROCESSES = 8;

    protected PDO $pdo;

    #[Test]
    public function it_adds_one_song_when_processes_report_it_at_the_same_moment(): void
    {
        $start = (string) (microtime(true) + 0.5);
        $processes = [];

        for ($number = 0; $number < self::PROCESSES; $number++) {
            $process = proc_open([PHP_BINARY, __DIR__ . '/remember.php', $start, ...$this->connection()], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $processes[] = [$process, $pipes[1], $pipes[2]];
        }

        $ids = [];

        foreach ($processes as [$process, $output, $errors]) {
            $ids[] = stream_get_contents($output);
            self::assertSame('', stream_get_contents($errors));
            self::assertSame(0, proc_close($process));
        }

        // Every process reports the same ten songs, and has to get the same ones back.
        self::assertCount(1, array_unique($ids));
        self::assertCount(10, $this->storage->search('', null, 100, null));
    }

    #[Test]
    public function it_joins_a_transaction_of_the_app(): void
    {
        $this->pdo->beginTransaction();
        $this->storage->lock(static fn(): null => null);
        self::assertTrue($this->pdo->inTransaction());
        $this->pdo->rollBack();
    }

    #[Test]
    public function it_keeps_nothing_of_failed_work_in_a_transaction_of_the_app(): void
    {
        $this->pdo->beginTransaction();

        try {
            $this->storage->lock(function (): never {
                new SongLibrary($this->storage, new FakeFinder())->remember(new SongReport('Artist', 'One'));
                $this->storage->addKey(str_repeat('a', 100), 'one');
                $this->pdo->exec('SELECT missing FROM missing');

                throw new RuntimeException('It did not fail.');
            });
        } catch (StorageException) {
            $this->storage->addKey('after', 'one');
            $this->pdo->commit();
        }

        self::assertSame([], $this->storage->search('', null, 10, null));
    }

    #[Test]
    public function it_sees_what_others_saved_after_the_transaction_of_the_app_began(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            self::markTestSkipped('SQLite refuses to write then, and does not show old rows.');
        }

        $other = new PDO(...$this->connection());
        $otherLibrary = new SongLibrary(new SqlSongStorage($other, 'test_'), new FakeFinder());
        $other->beginTransaction();
        $count = $other->prepare('SELECT COUNT(*) FROM test_songs');
        $count->execute();
        self::assertSame('0', (string) $count->fetchColumn());

        $library = new SongLibrary($this->storage, new FakeFinder());
        $song = $library->remember(new SongReport('Artist', 'One'));

        if (str_contains(print_r($this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION), true), 'MariaDB')) {
            // It asks to start the transaction again.
            $this->expectException(StorageException::class);
        }

        self::assertSame($song->id, $otherLibrary->remember(new SongReport('Artist', 'One', album: 'Album'))->id);
        $other->commit();

        self::assertCount(1, $library->search()->songs);
        self::assertSame('Album', $library->find($song->id)?->album);
    }

    #[Test]
    public function it_refuses_a_connection_that_mixes_up_empty_text_and_missing_values(): void
    {
        $this->pdo->setAttribute(PDO::ATTR_ORACLE_NULLS, PDO::NULL_TO_STRING);
        $this->expectException(InvalidArgumentException::class);

        new SqlSongStorage($this->pdo);
    }

    /**
     * The changelog tells people to do this.
     */
    #[Test]
    public function it_reads_songs_of_version_0_1_after_the_upgrade(): void
    {
        $song = new SongLibrary($this->storage, new FakeFinder())->remember(new SongReport('Artist', 'One'));

        foreach (['reported_album', 'reported_label', 'reported_isrc', 'failures'] as $column) {
            $this->pdo->exec("ALTER TABLE test_songs DROP COLUMN {$column}");
        }

        preg_match_all('/^ALTER TABLE .+;$/m', (string) file_get_contents(__DIR__ . '/../CHANGELOG.md'), $statements);
        self::assertCount(4, $statements[0]);

        foreach ($statements[0] as $statement) {
            $this->pdo->exec(str_replace('library_songs', 'test_songs', $statement));
        }

        self::assertEquals($song, $this->storage->find($song->id));
        $this->storage->save($song);
    }

    #[Test]
    public function it_goes_on_when_one_result_does_not_fit(): void
    {
        $finder = new FakeFinder();
        $clock = new FakeClock('2026-12-27 12:00:00 UTC');
        $storage = $this->storage;
        // Such as a value that is too long for the table.
        $broken = self::createStub(SongStorageInterface::class);
        $broken->method('lock')->willReturnCallback($storage->lock(...));
        $broken->method('find')->willReturnCallback($storage->find(...));
        $broken->method('due')->willReturnCallback($storage->due(...));
        $broken->method('findByKey')->willReturnCallback($storage->findByKey(...));
        $broken->method('save')->willReturnCallback(static function (Song $song) use ($storage): void {
            $storage->save($song->album === 'Too long' ? clone($song->notFound($song->createdAt, $song->createdAt)) : $song);

            if ($song->album === 'Too long') {
                throw new StorageException('It does not fit.');
            }
        });
        $library = new SongLibrary($broken, $finder, clock: $clock);
        $finder->answer('One', 'Artist', 'One', album: 'Too long');
        $first = $library->remember(new SongReport('Artist', 'One'));
        $library->remember(new SongReport('Artist', 'Two'));

        self::assertCount(2, $library->lookUpDue());
        $song = $library->find($first->id);
        self::assertSame([SongStatus::New, 0, 1], [$song?->status, $song?->misses, $song?->failures]);
        self::assertEquals($clock->time->modify('+1 hour'), $song?->nextLookUpAt);
    }

    #[Test]
    public function it_reports_database_errors_as_its_own(): void
    {
        $this->pdo->exec('DROP TABLE test_songs');
        $this->expectException(StorageException::class);

        $this->storage->find('1');
    }

    /**
     * What PDO needs to connect to an empty database.
     *
     * @return array{string, string, string} The DSN, user and password.
     */
    abstract protected function connection(): array;

    #[Override]
    protected function createStorage(): SongStorageInterface
    {
        $this->pdo = new PDO(...$this->connection());
        $storage = new SqlSongStorage($this->pdo, 'test_');
        $this->pdo->exec('DROP TABLE IF EXISTS test_songs');
        $this->pdo->exec('DROP TABLE IF EXISTS test_keys');
        $this->pdo->exec('DROP TABLE IF EXISTS test_locks');

        foreach ($storage->schema() as $statement) {
            $this->pdo->exec($statement);
        }

        return $storage;
    }
}
