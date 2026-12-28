Song Library
============

Remembers the songs a radio station or stream plays, so that each one is only looked up once.

> Early development: settings and class names can still change before version 1.0.

Stations play the same songs again and again. This package keeps what [Track Metadata](https://github.com/AmpedRadio/track-metadata) found about each one, such as the album, artwork and links, and uses it for every play on every station. Fix a song once, and it is right everywhere.

## Requirements

- PHP 8.5+ with the `mbstring` and `pdo` extensions, and those that Track Metadata needs
- SQLite, MySQL, MariaDB or PostgreSQL, unless you bring your own storage

## Installation

```bash
composer require ampedradio/song-library
```

## Usage

```php
use AmpedRadio\SongLibrary\Lookup\TrackMetadataFinder;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use AmpedRadio\TrackMetadata\TrackProfiler;

$storage = new SqlSongStorage($pdo);
$library = new SongLibrary($storage, new TrackMetadataFinder(new TrackProfiler()));

// Once, in a migration
foreach ($storage->schema() as $statement) {
    $pdo->exec($statement);
}

// For every song that plays. This never uses the network
$song = $library->remember(new SongReport('Santana', 'Smooth'));

// In the background, such as every minute
$library->lookUpDue();

$song = $library->find($song->id);
$song->album;
$song->artwork;
$song->links;
```

A `SongReport` can also have an `album`, `label`, `isrc` and `duration`. Only give the length of the song itself, not how long it was played. The ISRC and length are kept from the first report of a song, so that a later wrong one cannot spoil it for every station.

Set up `TrackProfiler` with the services you want and a `userAgent` that names your app. [Choosing services](https://github.com/AmpedRadio/track-metadata/blob/master/docs/choosing-services.md) helps with that, and explains the terms of each one.

### What is the same song

Case, accents, punctuation, a leading "The", featured artists and "Remastered" make no difference. These are songs of their own:

- Another version, such as live, acoustic or a radio edit
- Another remix
- A length that differs by more than 45 seconds

An ISRC also finds a song, but only when the artist and title are alike, because files can carry the wrong one. When a lookup shows that two spellings are one song, they are joined and both IDs keep working.

### When songs are looked up

| Song | Looked up |
|---|---|
| New | The next time `lookUpDue()` runs |
| Found | Again after 30 days, because links and pictures can change |
| Not found | After 1, 4, 16 and 64 days, and then every 90 days |
| A service was down | After an hour, and then after longer waits of up to a day |

Change this with `LibraryConfig`:

```php
use AmpedRadio\SongLibrary\Config\LibraryConfig;

$library = new SongLibrary($storage, $finder, new LibraryConfig(
    lengthTolerance: 30.0,
    refreshAfterDays: 60,
    refreshAfterDaysBySource: ['itunes' => 1],
));
```

`refreshAfterDaysBySource` takes the names `itunes`, `musicbrainz`, `cover-art-archive` and `theaudiodb`, or the name of your own source.

Pass a PSR-3 `logger` to `SongLibrary` to hear when a service could not answer, such as because of a wrong key.

If your `TrackProfiler` has a cache, keep its `cacheTtl` shorter than these times, or a refresh gets the old answer.

### Correcting songs

```php
use AmpedRadio\SongLibrary\Song\SongStatus;

$library->search(status: SongStatus::NotFound);

$song = $library->correct($id, artist: 'Santana', title: 'Smooth');
$library->merge($duplicateId, $id);
$library->split($duplicateId);
```

A lookup never changes what a person corrected. With another artist, title or ISRC, the song is looked up again. The first reported names stay in `originalArtist` and `originalTitle`.

`correct()` and `merge()` return the song that stays, which can have another ID. `correct()` can also set the `album`, `label`, `isrc` and `duration`.

`split()` undoes a merge, also one that a lookup made. Both songs are looked up again, and lookups never join them again.

### Transactions

When your app has a transaction open, the library's work is kept or undone together with it. MariaDB may then throw a `StorageException` when another process saved something in between. Start your transaction again.

### Your own storage or lookup

Implement `SongStorageInterface`, and extend `SongStorageTestCase` in your tests to check it. Implement `SongFinderInterface` to look songs up somewhere else.

## Development

```bash
composer install
composer check
```

The MySQL, MariaDB and PostgreSQL tests are skipped unless you set `TEST_MYSQL_DSN` and `TEST_PGSQL_DSN`, and the `USER` and `PASSWORD` for each.

## Security

See [SECURITY.md](SECURITY.md) to report a problem privately, and for advice on using the package safely.

## License

MIT. See [LICENSE](LICENSE).
