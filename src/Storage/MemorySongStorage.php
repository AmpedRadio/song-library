<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Storage;

use AmpedRadio\SongLibrary\Song\PlainText;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongStatus;
use Closure;
use DateTimeImmutable;
use Override;

/**
 * Keeps songs only while PHP runs. Useful in tests.
 */
final class MemorySongStorage implements SongStorageInterface
{
    /** @var array<string, Song> By ID. */
    private array $songs = [];

    /** @var array<string, array<string>> Song IDs by key. */
    private array $keys = [];

    #[Override]
    public function lock(Closure $work): mixed
    {
        [$songs, $keys] = [$this->songs, $this->keys];
        $isDone = false;

        try {
            $result = $work();
            $isDone = true;

            return $result;
        } finally {
            if (! $isDone) {
                [$this->songs, $this->keys] = [$songs, $keys];
            }
        }
    }

    #[Override]
    public function save(Song $song): void
    {
        $this->songs[$song->id] = $song;
        krsort($this->songs, SORT_STRING);
    }

    #[Override]
    public function find(string $id): ?Song
    {
        return $this->songs[$id] ?? null;
    }

    #[Override]
    public function addKey(string $key, string $songId): void
    {
        $this->keys[$key][$songId] = $songId;
        ksort($this->keys[$key], SORT_STRING);
    }

    #[Override]
    public function removeKey(string $key, string $songId): void
    {
        unset($this->keys[$key][$songId]);
    }

    #[Override]
    public function moveKeys(string $fromSongId, string $toSongId): void
    {
        foreach ($this->keys as $key => $songIds) {
            if (isset($songIds[$fromSongId])) {
                unset($this->keys[$key][$fromSongId]);
                $this->addKey($key, $toSongId);
            }
        }
    }

    #[Override]
    public function findByKey(string $key): array
    {
        return array_values(array_filter(array_map(
            $this->find(...),
            $this->keys[$key] ?? [],
        )));
    }

    #[Override]
    public function findMerged(array $intoIds): array
    {
        return array_reverse(array_values(array_filter($this->songs, static fn(Song $song): bool => in_array($song->mergedInto, $intoIds, true))));
    }

    #[Override]
    public function due(DateTimeImmutable $at): ?Song
    {
        $due = array_filter($this->songs, static fn(Song $song): bool => $song->nextLookUpAt !== null && $song->nextLookUpAt <= $at);
        usort($due, static fn(Song $a, Song $b): int => [$a->nextLookUpAt, $a->id] <=> [$b->nextLookUpAt, $b->id]);

        return array_first($due);
    }

    #[Override]
    public function search(string $text, ?SongStatus $status, int $limit, ?string $before): array
    {
        $words = array_filter(explode(' ', $text), static fn(string $word): bool => $word !== '');

        return array_slice(array_values(array_filter($this->songs, static fn(Song $song): bool => $song->mergedInto === null
            && ($status === null || $song->status === $status)
            && ($before === null || strcmp($song->id, $before) < 0)
            && array_all($words, static fn(string $word): bool => str_contains(PlainText::from("{$song->artist} {$song->title}"), $word)))), 0, $limit);
    }
}
