# Looking songs up

`remember()` never uses the network. Lookups happen in the background.

```php
use AmpedRadio\SongLibrary\Lookup\TrackMetadataFinder;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\TrackProfiler;

$profiler = new TrackProfiler(new ProfilerConfig(userAgent: 'MyRadioApp/1.0 (hello@example.com)'));
$library = new SongLibrary($storage, new TrackMetadataFinder($profiler));

$songs = $library->lookUpDue(limit: 20);
```

Run that every minute, such as with cron. One song can take a few seconds. Several processes can do this at the same time, because each song is set aside for 15 minutes while it is looked up.

To look one song up right away, use `$library->lookUp($id)`.

[Choosing services](https://github.com/AmpedRadio/track-metadata/blob/master/docs/choosing-services.md) helps you to choose where to look, and explains the terms of each service.

## Waiting times

| What happened | Next lookup |
|---|---|
| The song is new | The next time `lookUpDue()` runs |
| It was found | After 30 days, because links and pictures can change |
| It was not found | After 1, 4, 16 and 64 days, and then every 90 days |
| It was found before, but not this time | After 30 days. It keeps what it has |
| A service could not answer | After 1, 2, 4, 8 and 16 hours, and then every 24 hours |

```php
use AmpedRadio\SongLibrary\Config\LibraryConfig;

$config = new LibraryConfig(
    refreshAfterDays: 60,
    refreshAfterDaysBySource: ['itunes' => 1],
    retryAfterDays: 2,
    longestRetryDays: 30,
);
$library = new SongLibrary($storage, $finder, $config);
```

- `refreshAfterDaysBySource` is for services that do not allow keeping their data that long. The names are `itunes`, `musicbrainz`, `cover-art-archive` and `theaudiodb`, or that of your own source. The shortest time that applies to a song is used.
- `retryAfterDays` is the first wait after nothing was found. Every next one is four times as long, up to `longestRetryDays`.

If your `TrackProfiler` has a cache, keep its `cacheTtl` shorter than these times, or a refresh gets the old answer.

## What is used

Lookups use the names, album, label, ISRC and length that were reported first, or that a person corrected. What an earlier lookup found is not used, so that a wrong match cannot confirm itself.

- A result about another artist or title counts as not found.
- When a song was reported with an ISRC, and nothing was found with it or the match has another one, the song is looked up once more by its names. That way, a wrong ISRC is replaced.
- Links have to go to the service that they name. Other links, and addresses that are not safe, are left out.
- `$song->confidence` says how sure the match is, from 0 to 1.

## When something goes wrong

A lookup that fails does not stop the others. Pass a [PSR-3](https://www.php-fig.org/psr/psr-3/) logger to hear about it, such as because of a wrong key:

```php
$library = new SongLibrary($storage, $finder, logger: $logger);
```

| Level | What happened |
|---|---|
| `warning` | A service could not answer. The `source` and `problem` say which one, and why |
| `error` | The lookup threw an exception, or its result could not be saved. The `exception` has the details |

A `StorageException` means that the database could not be used at all.

## Your own lookup

Implement `SongFinderInterface`:

```php
use AmpedRadio\SongLibrary\Lookup\SongFinderInterface;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;
use AmpedRadio\TrackMetadata\TrackProfiler;

final readonly class ArchiveFinder implements SongFinderInterface
{
    /**
     * @param array<string, string> $albums By title.
     */
    public function __construct(
        private array $albums,
    ) {}

    public function find(Song $song): LookupResult
    {
        $album = $this->albums[$song->titleToLookUp()] ?? null;
        $track = new TrackProfiler()->fromText($song->artistToLookUp(), $song->titleToLookUp(), album: $album);

        return new LookupResult(track: $track, original: $track, country: 'US', confidence: $album === null ? 0.0 : 1.0);
    }
}
```

- Look for what `artistToLookUp()`, `titleToLookUp()`, `albumToLookUp()`, `labelToLookUp()` and `isrcToLookUp()` give.
- A `confidence` of 0 means that nothing was found. From 0.95, the song can be joined with another entry for the same song.
- Put a service that could not answer in `problems`, as `['name' => 'What went wrong.']`, so that the song is tried again soon.
