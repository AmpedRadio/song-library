<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests;

use AmpedRadio\SongLibrary\Exception\StorageException;
use AmpedRadio\SongLibrary\Storage\SongStorageInterface;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use AmpedRadio\SongLibrary\Testing\SongStorageTestCase;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\Test;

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
