<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Database;

use AmpedRadio\SongLibrary\Tests\SqlSongStorageTestCase;
use Override;

/**
 * Needs an empty PostgreSQL database: set TEST_PGSQL_DSN, such as "pgsql:host=127.0.0.1;dbname=songs",
 * and the USER and PASSWORD that go with it.
 */
final class PgsqlSongStorageTest extends SqlSongStorageTestCase
{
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
