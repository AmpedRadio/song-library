<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Database;

use AmpedRadio\SongLibrary\Tests\SqlSongStorageTestCase;
use Override;

/**
 * Needs an empty MySQL database: set TEST_MYSQL_DSN, such as "mysql:host=127.0.0.1;dbname=songs",
 * and the USER and PASSWORD that go with it.
 */
final class MysqlSongStorageTest extends SqlSongStorageTestCase
{
    #[Override]
    protected function connection(): array
    {
        $dsn = (string) getenv('TEST_MYSQL_DSN');

        if ($dsn === '') {
            self::markTestSkipped('TEST_MYSQL_DSN is not set.');
        }

        return [$dsn, (string) getenv('TEST_MYSQL_USER'), (string) getenv('TEST_MYSQL_PASSWORD')];
    }
}
