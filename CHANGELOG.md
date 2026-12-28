# Changelog

Notable changes to this project are documented here, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [0.3.1] - 2026-12-28

### Changed

- The README is shorter, and leaves the details to the pages in `docs`.

## [0.3.0] - 2026-12-28

### Added

- `searchIds()` gives the IDs that lead to the songs with some words, also those of songs that were merged. Use it to find what your app saved with those IDs.

### Changed

- **Breaking:** `findMerged()` in your own `SongStorageInterface` takes a list of IDs. `SongStorageTestCase` checks this.

## [0.2.1] - 2026-12-28

### Added

- A docs folder about recognizing, looking up and correcting songs, and about storage.

### Fixed

- When the first report of a song had another song's ISRC, the right one replaces it. The song is looked up once more by its names when nothing was found with the ISRC, or when the match has another one.

## [0.2.0] - 2026-12-28

Upgrading is recommended for everyone, because of the security fixes.

### Upgrading

The table of songs has four new columns. Run these, with your own prefix if you have one:

```sql
ALTER TABLE library_songs ADD COLUMN reported_album VARCHAR(500) NULL;
ALTER TABLE library_songs ADD COLUMN reported_label VARCHAR(500) NULL;
ALTER TABLE library_songs ADD COLUMN reported_isrc VARCHAR(12) NULL;
ALTER TABLE library_songs ADD COLUMN failures INTEGER NOT NULL DEFAULT 0;
```

Songs with names in alphabets where marks make other letters, such as Japanese, Hindi and Thai, are recognized in a new way. Such songs from before can be added once more. `merge()` joins them.

### Added

- `split()` undoes a merge.
- `correct()` can set the length of a song.
- `SongLibrary` takes a PSR-3 logger, which hears about services that could not answer and lookups that failed.
- `Song` has `reportedAlbum`, `reportedLabel`, `reportedIsrc` and `failures`, and methods that give what to look up.

### Changed

- **Breaking:** your own `SongStorageInterface` has to keep the new values of `Song`, and needs `findMerged()`. `SongStorageTestCase` checks this.
- **Breaking:** a connection with another `PDO::ATTR_ORACLE_NULLS` than `PDO::NULL_NATURAL` is refused, because songs could not be read with it.
- The ISRC and length of a song only come from its first report, a correction or, for the ISRC, a lookup.
- No more than 20 songs can share one ISRC or name.
- One lookup that throws, or whose result cannot be saved, no longer stops `lookUpDue()` and `lookUp()`. It is logged, and that song is tried again later.
- Correcting an ISRC leads to a new lookup.
- A search uses the first eight words.
- Error messages no longer repeat the ID that was asked for.

### Security

- A report with another song's ISRC can no longer turn one song into another, for every station.
- An ISRC only finds or joins songs when the artists are alike too.
- A result about another artist or title is not used.
- One wrong length can no longer stick to a song and keep it from being found.
- What a lookup gives is checked before it is saved: links, pictures, ISRC, year and confidence.
- Text from services can no longer fake lines in a log.

### Fixed

- What was found is not saved when a person corrected the ISRC during the lookup.
- A loop of merged songs or a damaged time in the database gives a `StorageException`.
- An uncertain match no longer confirms itself. Lookups only use what was reported or corrected, and not what an earlier lookup found.
- After a better match, the names, ISRC and details of the wrong one are forgotten.
- On MySQL, a song is no longer added twice when your app's transaction began before another process added it.
- Work that fails inside your app's transaction is undone completely, and the rest of your transaction can go on.
- PostgreSQL connections with another `datestyle` work.
- After a service was down, a song that was found before is tried again after an hour, and not after a day.
- Titles that only differ in marks that make another letter, such as "ハハ" and "パパ", are different songs.
- Case makes no difference in the names of `refreshAfterDaysBySource`.
- Control, invisible and direction-changing characters are removed from names.

## [0.1.0] - 2026-12-27

The first release. Settings and class names can still change before 1.0.

### Added

- Remember every song, so that it is looked up once and reused for every play on every station.
- Recognize a song by its ISRC or its names, whatever the case, accents or punctuation. Versions, remixes and clearly different lengths are songs of their own.
- Look songs up in the background with Track Metadata. Songs that were not found are tried again after longer and longer waits.
- Refresh links and pictures after a time you choose, which can be shorter for services that ask for it.
- Join two spellings that turn out to be the same song. Both IDs keep working.
- Correct and merge songs by hand. Lookups never change what a person corrected.
- Keep the songs in SQLite, MySQL, MariaDB or PostgreSQL, or in a storage of your own.

[0.3.1]: https://github.com/AmpedRadio/song-library/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/AmpedRadio/song-library/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/AmpedRadio/song-library/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/AmpedRadio/song-library/releases/tag/v0.2.0
[0.1.0]: https://github.com/AmpedRadio/song-library/releases/tag/v0.1.0
