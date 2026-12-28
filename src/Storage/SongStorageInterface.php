<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Storage;

use AmpedRadio\SongLibrary\Exception\StorageException;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongStatus;
use Closure;
use DateTimeImmutable;

/**
 * Keeps the songs.
 *
 * Implement this to keep them somewhere else, and extend SongStorageTestCase to check it. A storage only saves and
 * finds. SongLibrary decides what is the same song.
 */
interface SongStorageInterface
{
    /**
     * Does the work while no other process can do work in this library, and keeps all of it or nothing.
     *
     * @template TResult
     *
     * @param Closure(): TResult $work
     *
     * @return TResult
     *
     * @throws StorageException
     */
    public function lock(Closure $work): mixed;

    /**
     * Adds a song, or replaces the one with the same ID.
     *
     * @throws StorageException
     */
    public function save(Song $song): void;

    /**
     * Also finds songs that were merged into another one.
     *
     * @throws StorageException
     */
    public function find(string $id): ?Song;

    /**
     * Lets a song be found by a key. Several songs can have the same key, and adding one twice changes nothing.
     *
     * @throws StorageException
     */
    public function addKey(string $key, string $songId): void;

    /**
     * Takes a key away from one song. Other songs keep it.
     *
     * @throws StorageException
     */
    public function removeKey(string $key, string $songId): void;

    /**
     * Gives all keys of one song to another.
     *
     * @throws StorageException
     */
    public function moveKeys(string $fromSongId, string $toSongId): void;

    /**
     * Songs that were merged into any of these, and not those that were merged into them.
     *
     * @param list<string> $intoIds Up to a few thousand.
     *
     * @return list<Song> In the order of their IDs.
     *
     * @throws StorageException
     */
    public function findMerged(array $intoIds): array;

    /**
     * @return list<Song> In the order of their IDs.
     *
     * @throws StorageException
     */
    public function findByKey(string $key): array;

    /**
     * The song that has been due for a lookup the longest.
     *
     * @throws StorageException
     */
    public function due(DateTimeImmutable $at): ?Song;

    /**
     * Songs with all of the words in their artist or title, the highest ID first. Songs that were merged are left out.
     *
     * @param string $text Plain words, as PlainText makes them. Empty for all songs.
     * @param string|null $before Only songs with a lower ID.
     *
     * @return list<Song>
     *
     * @throws StorageException
     */
    public function search(string $text, ?SongStatus $status, int $limit, ?string $before): array;
}
