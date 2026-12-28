# Recognizing songs

The library decides whether two reports are about the same song. In these examples, `$library` is a `SongLibrary`.

```php
use AmpedRadio\SongLibrary\Song\SongReport;

$song = $library->remember(new SongReport('The Beatles', 'Help!'));
$same = $library->remember(new SongReport('BEATLES', 'Help (2009 Remaster)'));

$song->id === $same->id; // true
```

## By name

These make no difference:

- Case, punctuation and extra spaces
- Accents, in alphabets where they are only accents. In Japanese, Hindi or Thai, a mark can make another letter, so it counts
- A leading "The" in the artist
- Featured artists, in the artist or the title
- A remaster

These are songs of their own:

- A radio edit, or a live, acoustic, instrumental, karaoke, demo or extended version
- Another remix, or another live recording
- The same names with a clearly different length

## By length

Two lengths may differ by 45 seconds. Change that with `lengthTolerance` in `LibraryConfig`. A song without a length fits any length.

```php
$long = $library->remember(new SongReport('Iron Butterfly', 'In-A-Gadda-Da-Vida', duration: 1025.0));
$short = $library->remember(new SongReport('Iron Butterfly', 'In-A-Gadda-Da-Vida', duration: 172.0));

$long->id === $short->id; // false
```

When a report has no length and several songs fit, one that was found or corrected is used first, and then the oldest.

Report the length of the song itself. How long it was played is shorter when a host talks over the end, and would make it look like another version.

## By ISRC

An ISRC is the code of one recording. It finds a song when the artist and title are alike too, such as with a small spelling mistake. It is never enough on its own, because files often carry the code of another song.

## The first report decides

Stations share these songs, so one station must not be able to spoil a song for the others.

| Detail | First report | Later reports |
|---|---|---|
| Artist and title | Kept in `originalArtist` and `originalTitle`, and used for lookups | Not used |
| ISRC and length | Kept, and used for lookups | Not used |
| Album and label | Kept, and used for lookups | Shown when there was none, until a lookup finds it |

A person can [correct](correcting-songs.md) all of them.

## When a lookup shows that two are the same

`Santanna - Smoth` and `Santana - Smooth` start as two songs. When a lookup is at least 95% sure that the first is `Santana - Smooth`, the two are joined. Both IDs keep working, and so do both spellings. The song that a person corrected stays, or else the oldest.

Songs are not joined when their lengths are clearly different, or when people corrected both.

## Limits

At most 20 songs can have the same ISRC or the same names. Text is cut after 500 characters, and control and invisible characters are removed.
