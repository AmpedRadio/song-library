<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit\Storage;

use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use AmpedRadio\SongLibrary\Exception\StorageException;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use AmpedRadio\SongLibrary\Tests\FakeFinder;
use AmpedRadio\SongLibrary\Tests\SqlSongStorageTestCase;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

final class SqliteSongStorageTest extends SqlSongStorageTestCase
{
    private string $path = '';

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->path);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['songs; DROP TABLE users'])]
    public function it_refuses_a_prefix_that_is_not_a_plain_word(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SqlSongStorage($this->pdo, $prefix);
    }

    #[Test]
    public function it_refuses_a_connection_that_hides_errors(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SqlSongStorage(new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]));
    }

    #[Test]
    public function it_reports_a_time_that_cannot_be_read_as_its_own(): void
    {
        $song = new SongLibrary($this->storage, new FakeFinder())->remember(new SongReport('Artist', 'One'));
        $this->pdo->exec("UPDATE test_songs SET created_at = 'tomorrow'");
        $this->expectException(StorageException::class);

        $this->storage->find($song->id);
    }

    #[Override]
    protected function connection(): array
    {
        if ($this->path === '') {
            $this->path = (string) tempnam(sys_get_temp_dir(), 'songs');
        }

        return ["sqlite:{$this->path}", '', ''];
    }
}
