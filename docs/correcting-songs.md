# Correcting songs

A correction is right for every play on every station, and a lookup never changes it again.

```php
use AmpedRadio\SongLibrary\Song\SongStatus;

// Songs that no service knew are a good place to start
foreach ($library->search(status: SongStatus::NotFound)->songs as $song) {
    echo "{$song->id}: {$song->artist} - {$song->title}\n";
}

$song = $library->correct($id, artist: 'Santana', title: 'Smooth');
```

`correct()` takes an `artist`, `title`, `album`, `label`, `isrc` and `duration`.

- What you leave out stays as it is.
- Empty text removes an album, label or ISRC, and `0.0` removes a length. Lookups leave it empty.
- Correcting the artist also confirms the title, and the other way around.
- With another artist or title, what was found is removed, and the song is looked up again.
- With another ISRC or length, the song is looked up again.
- When the library already has a song with these names, the two become one.

Always use the song that you get back. After two songs became one, it can have another ID. The old ID keeps working.

`$song->correctedFields` lists what a person has set.

## What to do when

| Problem | Solution |
|---|---|
| The names are misspelled | `correct($id, artist: ..., title: ...)` |
| The names are right, but the album and links are of another recording | `correct($id, isrc: ...)`, with the ISRC of the right one |
| The song is not found, and its length is wrong | `correct($id, duration: ...)` |
| One song is in the library twice | `merge($duplicateId, $id)` |
| Two songs were joined by mistake | `split($id)` |

## Finding what your app saved

Your app can have saved a song's ID under its old names, or the ID of a song that was merged. `searchIds()` gives all IDs that lead to the songs with some words:

```php
$ids = $library->searchIds('santana smooth');
```

It looks at up to 500 songs, the newest first.

## Merging

```php
$song = $library->merge($duplicateId, $id);
```

The first song disappears into the second. Its ID and names lead to the second one from then on, which takes over details that it did not have.

## Splitting

`split()` undoes a merge, also one that a lookup made. Give the ID of the song that disappeared:

```php
$song = $library->split($duplicateId);
```

- Its own ID and names lead to it again.
- The other song forgets what was found, because that can be about either of them.
- Both are looked up again.
- The names of both count as corrected, so a lookup never joins them again. Correct them when they are not right.

Songs that were merged into it before stay with it. Plays that your app saved with the ID of the other song keep that ID.

## Who may do this

A correction shows everywhere the song was played, so only let people you trust do this.
