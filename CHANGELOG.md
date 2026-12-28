# Changelog

Notable changes to this project are documented here, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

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
