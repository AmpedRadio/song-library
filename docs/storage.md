# Storage

`SqlSongStorage` keeps songs in SQLite, MySQL, MariaDB or PostgreSQL. Pass the connection that your app already has.

```php
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;

$storage = new SqlSongStorage($pdo);

// Once, in a migration
foreach ($storage->schema() as $statement) {
    $pdo->exec($statement);
}
```

- `PDO::ATTR_ERRMODE` has to be `PDO::ERRMODE_EXCEPTION`, which is the default.
- `PDO::ATTR_ORACLE_NULLS` has to be `PDO::NULL_NATURAL`, which is the default.
- MySQL and MariaDB connections need `charset=utf8mb4`.

Times are saved in UTC.

## Tables

| Table | What is in it |
|---|---|
| `library_songs` | The songs. One that was merged stays, with the ID of the other song in `merged_into` |
| `library_keys` | What each song is recognized by |
| `library_locks` | One row, which makes processes wait for each other |

To use another prefix than `library_`, pass it as the second argument:

```php
$storage = new SqlSongStorage($pdo, 'radio_');
```

Let the library change these tables. When you only change a name in `library_songs`, the song is still recognized by the old one.

## Upgrading

When a version changes the tables, the [changelog](../CHANGELOG.md) has the SQL for it. `schema()` is only for new tables.

## Transactions

When your app has a transaction open, the library's work is kept or undone together with it. When the library's work fails, only that is undone, and your transaction can go on.

MariaDB may throw a `StorageException` when another process saved something after your transaction began. Start your transaction again.

Only one process at a time can add or change songs, so keep such transactions short. Do not call `lookUpDue()` or `lookUp()` inside one, because the others would have to wait for the network.

## In tests

`MemorySongStorage` keeps songs only while PHP runs:

```php
use AmpedRadio\SongLibrary\Storage\MemorySongStorage;

$storage = new MemorySongStorage();
```

## Your own storage

Implement `SongStorageInterface`. A storage only saves and finds. `SongLibrary` decides what is the same song.

Then extend `SongStorageTestCase`, which checks what the library needs. This takes PHPUnit 13:

```php
use AmpedRadio\SongLibrary\Storage\SongStorageInterface;
use AmpedRadio\SongLibrary\Testing\SongStorageTestCase;

final class MySongStorageTest extends SongStorageTestCase
{
    protected function createStorage(): SongStorageInterface
    {
        return new MySongStorage();
    }
}
```

It cannot check that `lock()` keeps other processes out, so test that yourself.
