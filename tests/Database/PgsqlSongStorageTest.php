<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Database;

use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Tests\FakeFinder;
use AmpedRadio\SongLibrary\Tests\SqlSongStorageTestCase;
use Override;
use PHPUnit\Framework\Attributes\Test;

/**
 * Needs an empty PostgreSQL database: set TEST_PGSQL_DSN, such as "pgsql:host=127.0.0.1;dbname=songs",
 * and the USER and PASSWORD that go with it.
 */
final class PgsqlSongStorageTest extends SqlSongStorageTestCase
{
    #[Test]
    public function it_reads_times_whatever_the_connection_shows(): void
    {
        $this->pdo->exec("SET datestyle = 'SQL, DMY'");
        $song = new SongLibrary($this->storage, new FakeFinder())->remember(new SongReport('Artist', 'One'));

        self::assertEquals($song, $this->storage->find($song->id));
    }

    #[Override]
    protected function connection(): array
    {
        $dsn = (string) getenv('TEST_PGSQL_DSN');

        if ($dsn === '') {
            self::markTestSkipped('TEST_PGSQL_DSN is not set.');
        }

        return [$dsn, (string) getenv('TEST_PGSQL_USER'), (string) getenv('TEST_PGSQL_PASSWORD')];
    }
}
