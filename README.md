Song Library
============

Remembers the songs a radio station or stream plays, so that each one is only looked up once.

> Early development: there is no release yet, and settings and class names can still change.

Stations play the same songs again and again. This package keeps what [Track Metadata](https://github.com/AmpedRadio/track-metadata) found about each one, such as the album, artwork and links, and uses it for every play on every station. Fix a song once, and it is right everywhere.

## Requirements

- PHP 8.5+ with the `mbstring` and `pdo` extensions, and those that Track Metadata needs
- SQLite, MySQL, MariaDB or PostgreSQL, unless you bring your own storage

## Development

```bash
composer install
composer check
```

## License

MIT. See [LICENSE](LICENSE).
