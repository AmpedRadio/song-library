# Changelog

Notable changes to this project are documented here, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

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

- `SongLibrary` takes a PSR-3 logger, which hears about services that could not answer and lookups that failed.
- `Song` has `reportedAlbum`, `reportedLabel`, `reportedIsrc` and `failures`, and methods that give what to look up.

### Changed

- **Breaking:** your own `SongStorageInterface` has to keep the new values of `Song`. `SongStorageTestCase` checks this.
- **Breaking:** a connection with another `PDO::ATTR_ORACLE_NULLS` than `PDO::NULL_NATURAL` is refused, because songs could not be read with it.
- One lookup that throws no longer stops `lookUpDue()` and `lookUp()`. It is logged, and that song is tried again later.
- Correcting an ISRC leads to a new lookup.
- A search uses the first eight words.
- Error messages no longer repeat the ID that was asked for.

### Fixed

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

[0.1.0]: https://github.com/AmpedRadio/song-library/releases/tag/v0.1.0
