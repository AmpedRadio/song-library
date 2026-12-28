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

Case, accents, punctuation, a leading "The", featured artists and "Remastered" make no difference. Another version, another remix, or a length that differs by more than 45 seconds is a song of its own.

An ISRC also finds a song, but only when the artist and title are alike, because files can carry the wrong one. When a lookup shows that two spellings are one song, they are joined and both IDs keep working.

[Recognizing songs](docs/recognizing-songs.md) has the details.

### When songs are looked up

New songs are looked up the next time `lookUpDue()` runs. Songs that were found are refreshed every 30 days, and those that were not are tried again after longer and longer waits.

[Looking songs up](docs/looking-songs-up.md) shows how to change this, how to log failures, and how to use your own lookup.

### Correcting songs

```php
$song = $library->correct($id, artist: 'Santana', title: 'Smooth');
$song = $library->merge($duplicateId, $id);
$song = $library->split($duplicateId);
```

A lookup never changes what a person corrected. `split()` undoes a merge, also one that a lookup made.

[Correcting songs](docs/correcting-songs.md) says which one to use when.

### Storage

[Storage](docs/storage.md) covers the tables, upgrading, transactions, and how to keep songs somewhere else.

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
