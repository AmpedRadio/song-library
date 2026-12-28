Song Library
============

Remembers the songs a radio station or stream plays, so that each one is only looked up once.

> Early development: settings and class names can still change before version 1.0.

- Finds the album, artwork and links of each song with [Track Metadata](https://github.com/AmpedRadio/track-metadata), and keeps them for every play on every station.
- Knows that "BEATLES - Help (2009 Remaster)" and "The Beatles - Help!" are the same song.
- Lets you fix a song once, so that it is right everywhere. A lookup never changes what a person corrected.

## Requirements

- PHP 8.5+ with the `mbstring` and `pdo` extensions, and those that Track Metadata needs
- SQLite, MySQL, MariaDB or PostgreSQL, or [your own storage](docs/storage.md#your-own-storage)

## Installation

```bash
composer require ampedradio/song-library
```

Then [create the tables](docs/storage.md).

## Usage

```php
use AmpedRadio\SongLibrary\Lookup\TrackMetadataFinder;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use AmpedRadio\TrackMetadata\TrackProfiler;

$library = new SongLibrary(new SqlSongStorage($pdo), new TrackMetadataFinder(new TrackProfiler()));

// For every song that plays. This never uses the network
$song = $library->remember(new SongReport('Santana', 'Smooth'));

// In the background, such as every minute
$library->lookUpDue();

$song = $library->find($song->id);
$song->album;
$song->artwork;
$song->links;
```

The online services have their own limits and terms. Read [Choosing services](https://github.com/AmpedRadio/track-metadata/blob/master/docs/choosing-services.md) before you go live.

## Documentation

- [Recognizing songs](docs/recognizing-songs.md): what counts as the same song
- [Looking songs up](docs/looking-songs-up.md): when it happens, failures, and your own lookup
- [Correcting songs](docs/correcting-songs.md): fixing, merging and splitting
- [Storage](docs/storage.md): tables, upgrading and transactions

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
