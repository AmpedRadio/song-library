<?php

declare(strict_types=1);

/*
 * Reports ten songs at a given moment, and prints their IDs. Several of these run at the same time in
 * SqlSongStorageTestCase.
 */

use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use AmpedRadio\SongLibrary\Tests\FakeFinder;

require __DIR__ . '/../vendor/autoload.php';

[, $start, $dsn, $user, $password] = $argv ?? [];
$library = new SongLibrary(new SqlSongStorage(new PDO($dsn, $user, $password), 'test_'), new FakeFinder());
usleep(max(0, (int) (((float) $start - microtime(true)) * 1_000_000)));

for ($number = 0; $number < 10; $number++) {
    echo $library->remember(new SongReport('Artist', "Song {$number}"))->id, ' ';
}
