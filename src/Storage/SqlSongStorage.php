<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Storage;

use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use AmpedRadio\SongLibrary\Exception\StorageException;
use AmpedRadio\SongLibrary\Song\PlainText;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongStatus;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Override;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Keeps songs in a SQLite, MySQL, MariaDB or PostgreSQL database.
 *
 * Pass the connection your app already has. Create the tables once, with your own migrations:
 *
 *     foreach ($storage->schema() as $statement) {
 *         $pdo->exec($statement);
 *     }
 *
 * Times are stored in UTC. MySQL connections must use the "utf8mb4" character set.
 */
final class SqlSongStorage implements SongStorageInterface
{
    private const array COLUMNS = [
        'id', 'artist', 'title', 'original_artist', 'original_title', 'created_at', 'status', 'album', 'label', 'isrc', 'genre',
        'release_year', 'duration_ms', 'links', 'artwork', 'artist_images', 'confidence', 'misses', 'looked_up_at', 'next_look_up_at',
        'corrected_fields', 'merged_into', 'search_text', 'reported_album', 'reported_label', 'reported_isrc', 'failures',
    ];

    private const string TIME_FORMAT = 'Y-m-d H:i:s.v';

    private readonly string $driver;

    /** How many locks are inside each other. */
    private int $depth = 0;

    /** MySQL shows a transaction the rows as they were when it began, unless they are read for a change. */
    private bool $mayReadOldRows = false;

    /**
     * @param string $prefix What the names of the tables start with.
     *
     * @throws InvalidArgumentException when the database is not supported, or the prefix is not a plain word
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $prefix = 'library_',
    ) {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if (! is_string($driver) || ! in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new InvalidArgumentException('Only SQLite, MySQL, MariaDB and PostgreSQL are supported.');
        }

        if ($pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new InvalidArgumentException('Set PDO::ATTR_ERRMODE to PDO::ERRMODE_EXCEPTION, or errors would go unnoticed.');
        }

        if ($pdo->getAttribute(PDO::ATTR_ORACLE_NULLS) !== PDO::NULL_NATURAL) {
            throw new InvalidArgumentException('Leave PDO::ATTR_ORACLE_NULLS at PDO::NULL_NATURAL, or empty text and missing values would be mixed up.');
        }

        // It becomes part of the SQL.
        if (preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $prefix) !== 1) {
            throw new InvalidArgumentException('The prefix may only have lowercase letters, digits and "_", and up to 30 of them.');
        }

        $this->driver = $driver;
    }

    /**
     * @return list<string> The SQL that creates the tables.
     */
    public function schema(): array
    {
        [$time, $json, $options] = match ($this->driver) {
            'mysql' => ['DATETIME(3)', 'MEDIUMTEXT', ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin'],
            'pgsql' => ['TIMESTAMP(3)', 'TEXT', ''],
            default => ['TEXT', 'TEXT', ''],
        };

        return [
            <<<SQL
                CREATE TABLE {$this->prefix}songs (
                    id VARCHAR(36) NOT NULL PRIMARY KEY,
                    artist VARCHAR(500) NOT NULL,
                    title VARCHAR(500) NOT NULL,
                    original_artist VARCHAR(500) NOT NULL,
                    original_title VARCHAR(500) NOT NULL,
                    created_at {$time} NOT NULL,
                    status VARCHAR(20) NOT NULL,
                    album VARCHAR(500) NULL,
                    label VARCHAR(500) NULL,
                    isrc VARCHAR(12) NULL,
                    genre VARCHAR(500) NULL,
                    release_year INTEGER NULL,
                    duration_ms INTEGER NULL,
                    links {$json} NOT NULL,
                    artwork {$json} NOT NULL,
                    artist_images {$json} NOT NULL,
                    confidence INTEGER NOT NULL,
                    misses INTEGER NOT NULL,
                    looked_up_at {$time} NULL,
                    next_look_up_at {$time} NULL,
                    corrected_fields VARCHAR(100) NOT NULL,
                    merged_into VARCHAR(36) NULL,
                    search_text TEXT NOT NULL,
                    reported_album VARCHAR(500) NULL,
                    reported_label VARCHAR(500) NULL,
                    reported_isrc VARCHAR(12) NULL,
                    failures INTEGER NOT NULL
                ){$options}
                SQL,
            "CREATE INDEX {$this->prefix}songs_due ON {$this->prefix}songs (next_look_up_at, id)",
            <<<SQL
                CREATE TABLE {$this->prefix}keys (
                    song_key VARCHAR(100) NOT NULL,
                    song_id VARCHAR(36) NOT NULL,
                    PRIMARY KEY (song_key, song_id)
                ){$options}
                SQL,
            "CREATE INDEX {$this->prefix}keys_song ON {$this->prefix}keys (song_id)",
            <<<SQL
                CREATE TABLE {$this->prefix}locks (
                    name VARCHAR(100) NOT NULL PRIMARY KEY,
                    locked_at {$time} NOT NULL
                ){$options}
                SQL,
        ];
    }

    #[Override]
    public function lock(Closure $work): mixed
    {
        // Your app may have started a transaction already. The work is then kept or undone together with yours.
        $isOwn = ! $this->pdo->inTransaction();
        // MySQL forgets the first savepoint when another gets the same name.
        $savepoint = 'song_library_' . ++$this->depth;
        $mayReadOldRows = $this->mayReadOldRows;

        try {
            if ($isOwn) {
                $this->pdo->beginTransaction();
            } else {
                $this->pdo->exec("SAVEPOINT {$savepoint}");
            }

            // Writing the row makes others wait for it until the transaction ends, in all of these databases.
            $this->upsert('locks', 'name', ['name' => 'library', 'locked_at' => gmdate('Y-m-d H:i:s')]);
            $this->mayReadOldRows = $mayReadOldRows || (! $isOwn && $this->driver === 'mysql');
            $result = $work();

            if ($isOwn) {
                $this->pdo->commit();
            } else {
                $this->pdo->exec("RELEASE SAVEPOINT {$savepoint}");
            }

            return $result;
        } catch (Throwable $exception) {
            $this->undo($isOwn, $savepoint);

            throw $exception instanceof PDOException ? $this->failure($exception) : $exception;
        } finally {
            $this->mayReadOldRows = $mayReadOldRows;
            $this->depth--;
        }
    }

    #[Override]
    public function save(Song $song): void
    {
        $this->upsert('songs', 'id', array_combine(self::COLUMNS, [
            $song->id,
            $song->artist,
            $song->title,
            $song->originalArtist,
            $song->originalTitle,
            $this->time($song->createdAt),
            $song->status->value,
            $song->album,
            $song->label,
            $song->isrc,
            $song->genre,
            $song->year,
            $song->duration === null ? null : (int) round($song->duration * 1000),
            LinkJson::encode($song->links),
            LinkJson::encode($song->artwork),
            LinkJson::encode($song->artistImages),
            (int) round($song->confidence * 1000),
            $song->misses,
            $this->time($song->lookedUpAt),
            $this->time($song->nextLookUpAt),
            implode(',', $song->correctedFields),
            $song->mergedInto,
            PlainText::from("{$song->artist} {$song->title}"),
            $song->reportedAlbum,
            $song->reportedLabel,
            $song->reportedIsrc,
            $song->failures,
        ]));
    }

    #[Override]
    public function find(string $id): ?Song
    {
        // It can come from a visitor, and some databases refuse such text.
        if (! mb_check_encoding($id, 'UTF-8') || str_contains($id, "\0")) {
            return null;
        }

        return array_first($this->select('id = ?', [$id], 'id', limit: 1));
    }

    #[Override]
    public function addKey(string $key, string $songId): void
    {
        $this->run(match ($this->driver) {
            'mysql' => "INSERT INTO {$this->prefix}keys (song_key, song_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE song_id = song_id",
            default => "INSERT INTO {$this->prefix}keys (song_key, song_id) VALUES (?, ?) ON CONFLICT DO NOTHING",
        }, [$key, $songId]);
    }

    #[Override]
    public function removeKey(string $key, string $songId): void
    {
        $this->run("DELETE FROM {$this->prefix}keys WHERE song_key = ? AND song_id = ?", [$key, $songId]);
    }

    #[Override]
    public function moveKeys(string $fromSongId, string $toSongId): void
    {
        $keys = $this->run("SELECT song_key FROM {$this->prefix}keys WHERE song_id = ?{$this->forChange()}", [$fromSongId])->fetchAll(PDO::FETCH_COLUMN);

        foreach (array_filter($keys, is_string(...)) as $key) {
            $this->addKey($key, $toSongId);
        }

        $this->run("DELETE FROM {$this->prefix}keys WHERE song_id = ?", [$fromSongId]);
    }

    #[Override]
    public function findByKey(string $key): array
    {
        return $this->select("id IN (SELECT song_id FROM {$this->prefix}keys WHERE song_key = ?{$this->forChange()})", [$key], 'id');
    }

    #[Override]
    public function findMerged(array $intoIds): array
    {
        return $intoIds === [] ? [] : $this->select('merged_into IN (' . implode(', ', array_fill(0, count($intoIds), '?')) . ')', $intoIds, 'id');
    }

    #[Override]
    public function due(DateTimeImmutable $at): ?Song
    {
        return array_first($this->select('next_look_up_at <= ?', [$this->time($at)], 'next_look_up_at, id', limit: 1));
    }

    #[Override]
    public function search(string $text, ?SongStatus $status, int $limit, ?string $before): array
    {
        $where = ['merged_into IS NULL'];
        $values = [];

        if ($status !== null) {
            $where[] = 'status = ?';
            $values[] = $status->value;
        }

        if ($before !== null) {
            $where[] = 'id < ?';
            $values[] = $before;
        }

        foreach (array_filter(explode(' ', $text), static fn(string $word): bool => $word !== '') as $word) {
            $where[] = "search_text LIKE ? ESCAPE '!'";
            $values[] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word) . '%';
        }

        return $this->select(implode(' AND ', $where), $values, 'id DESC', $limit);
    }

    private function undo(bool $isOwn, string $savepoint): void
    {
        try {
            if ($isOwn && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            } elseif (! $isOwn) {
                $this->pdo->exec("ROLLBACK TO SAVEPOINT {$savepoint}");
            }
        } catch (PDOException) {
            // The database already undid everything, such as after a deadlock. The first error says more.
        }
    }

    /**
     * @param array<string, int|string|null> $row Values by column.
     */
    private function upsert(string $table, string $key, array $row): void
    {
        $columns = array_keys($row);
        $isMysql = $this->driver === 'mysql';
        $updates = array_map(
            static fn(string $column): string => $isMysql ? "{$column} = VALUES({$column})" : "{$column} = excluded.{$column}",
            array_filter($columns, static fn(string $column): bool => $column !== $key),
        );

        $this->run(
            "INSERT INTO {$this->prefix}{$table} (" . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ') '
                . ($isMysql ? 'ON DUPLICATE KEY UPDATE ' : "ON CONFLICT ({$key}) DO UPDATE SET ") . implode(', ', $updates),
            array_values($row),
        );
    }

    /**
     * @param list<int|string|null> $values
     *
     * @return list<Song>
     */
    private function select(string $where, array $values, string $order, ?int $limit = null): array
    {
        // PostgreSQL writes times the way the connection is set to, such as "27/12/2026".
        $columns = implode(', ', array_map(
            fn(string $column): string => $this->driver === 'pgsql' && str_ends_with($column, '_at') ? "to_char({$column}, 'YYYY-MM-DD HH24:MI:SS.MS')" : $column,
            self::COLUMNS,
        ));
        $statement = $this->run(
            "SELECT {$columns} FROM {$this->prefix}songs WHERE {$where} ORDER BY {$order}" . ($limit === null ? '' : " LIMIT {$limit}") . $this->forChange(),
            $values,
        );
        $songs = [];

        while (is_array($row = $statement->fetch(PDO::FETCH_NUM))) {
            $songs[] = $this->song($row);
        }

        return $songs;
    }

    /**
     * @param list<int|string|null> $values
     */
    private function run(string $sql, array $values): PDOStatement
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement;
        } catch (PDOException $exception) {
            throw $this->failure($exception);
        }
    }

    private function forChange(): string
    {
        return $this->mayReadOldRows ? ' FOR UPDATE' : '';
    }

    private function failure(PDOException $exception): StorageException
    {
        return new StorageException("The database could not do this: {$exception->getMessage()}", previous: $exception);
    }

    /**
     * @param array<mixed> $values In the order of the columns.
     */
    private function song(array $values): Song
    {
        $row = array_map(
            static fn(mixed $value): ?string => is_scalar($value) ? (string) $value : null,
            array_combine(self::COLUMNS, $values),
        );
        $read = static fn(string $column): string => $row[$column] ?? throw new StorageException("The column {$column} is empty.");
        $time = fn(string $column): ?DateTimeImmutable => $row[$column] === null ? null : $this->readTime($row[$column]);

        return new Song(
            id: $read('id'),
            artist: $read('artist'),
            title: $read('title'),
            originalArtist: $read('original_artist'),
            originalTitle: $read('original_title'),
            createdAt: $this->readTime($read('created_at')),
            status: SongStatus::tryFrom($read('status')) ?? SongStatus::New,
            album: $row['album'],
            label: $row['label'],
            isrc: $row['isrc'],
            genre: $row['genre'],
            year: $row['release_year'] === null ? null : (int) $row['release_year'],
            duration: $row['duration_ms'] === null ? null : (int) $row['duration_ms'] / 1000,
            links: LinkJson::serviceLinks($read('links')),
            artwork: LinkJson::artwork($read('artwork')),
            artistImages: LinkJson::artistImages($read('artist_images')),
            confidence: (int) $read('confidence') / 1000,
            misses: (int) $read('misses'),
            lookedUpAt: $time('looked_up_at'),
            nextLookUpAt: $time('next_look_up_at'),
            correctedFields: $read('corrected_fields') === '' ? [] : explode(',', $read('corrected_fields')),
            mergedInto: $row['merged_into'],
            reportedAlbum: $row['reported_album'],
            reportedLabel: $row['reported_label'],
            reportedIsrc: $row['reported_isrc'],
            failures: (int) $read('failures'),
        );
    }

    private function readTime(string $time): DateTimeImmutable
    {
        $read = DateTimeImmutable::createFromFormat(self::TIME_FORMAT, $time, new DateTimeZone('UTC'));

        return $read === false ? throw new StorageException('A time in the database cannot be read.') : $read;
    }

    /**
     * @return ($time is null ? null : string)
     */
    private function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format(self::TIME_FORMAT);
    }
}
