<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary;

use AmpedRadio\SongLibrary\Config\LibraryConfig;
use AmpedRadio\SongLibrary\Exception\InvalidArgumentException;
use AmpedRadio\SongLibrary\Exception\SongNotFoundException;
use AmpedRadio\SongLibrary\Exception\StorageException;
use AmpedRadio\SongLibrary\Lookup\SongFinderInterface;
use AmpedRadio\SongLibrary\Song\CleanText;
use AmpedRadio\SongLibrary\Song\Duration;
use AmpedRadio\SongLibrary\Song\PlainText;
use AmpedRadio\SongLibrary\Song\SameSong;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongKey;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\Song\SongStatus;
use AmpedRadio\SongLibrary\Song\UtcTime;
use AmpedRadio\SongLibrary\Storage\SongPage;
use AmpedRadio\SongLibrary\Storage\SongStorageInterface;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;
use AmpedRadio\TrackMetadata\Lookup\MatchScorer;
use AmpedRadio\TrackMetadata\Lookup\TrackMatch;
use AmpedRadio\TrackMetadata\Name\IsrcParser;
use AmpedRadio\TrackMetadata\TrackProfile;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Remembers songs, so that each one is only looked up once.
 *
 * `remember()` is quick and never uses the network, so it can be called for every song that plays. Call `lookUpDue()`
 * in the background, such as every minute, to find out more about new songs and to keep the others up to date.
 *
 *     $song = $library->remember(new SongReport('Santana', 'Smooth'));
 *     $library->lookUpDue();
 *     $library->find($song->id)->artwork;
 */
final readonly class SongLibrary
{
    /** While one process looks a song up, others leave it alone. If it crashes, the song is due again after this. */
    private const string LOOKUP_TIME = '+15 minutes';

    private const int SHORTEST_PROBLEM_WAIT = 3_600;

    private const int LONGEST_PROBLEM_WAIT = 86_400;

    /** Every word takes time, and visitors can type a lot of them. */
    private const int MOST_WORDS = 8;

    /** Songs with one ISRC or name. A hostile station could make up thousands, and each report would compare them all. */
    private const int MOST_PER_KEY = 20;

    /** Two songs are only joined without a person's help when the services are this sure. */
    private const float SURE = 0.95;

    private SameSong $names;

    /**
     * @param LoggerInterface $logger Hears about lookups that failed, such as when a service is down.
     */
    public function __construct(
        private SongStorageInterface $storage,
        private SongFinderInterface $finder,
        private LibraryConfig $config = new LibraryConfig(),
        private ClockInterface $clock = new SystemClock(),
        MatchScorer $scorer = new MatchScorer(),
        private LoggerInterface $logger = new NullLogger(),
    ) {
        $this->names = new SameSong($scorer);
    }

    /**
     * Gives the song that this is, and adds it when it is new. Details that were missing are filled in.
     *
     * @throws StorageException
     */
    public function remember(SongReport $report): Song
    {
        $known = $this->known($report);

        // Almost every song is known and complete, so this needs no lock.
        if ($known !== null && $known->hasDetailsFrom($report)) {
            return $known;
        }

        return $this->storage->lock(function () use ($report): Song {
            // Another process may have added it in the meantime.
            $known = $this->known($report);

            if ($known !== null) {
                $song = $known->withDetailsFrom($report);
                $this->storage->save($song);

                return $song;
            }

            $now = $this->now();
            $song = new Song(
                id: $this->newId($now),
                artist: $report->artist,
                title: $report->title,
                originalArtist: $report->artist,
                originalTitle: $report->title,
                createdAt: $now,
                album: $report->album,
                label: $report->label,
                isrc: $report->isrc,
                duration: $report->duration,
                nextLookUpAt: $now,
                reportedAlbum: $report->album,
                reportedLabel: $report->label,
                reportedIsrc: $report->isrc,
            );
            $this->storage->save($song);
            $this->share(SongKey::forNames($report->artist, $report->title), $song);

            if ($report->isrc !== null) {
                $this->share(SongKey::forIsrc($report->isrc), $song);
            }

            return $song;
        });
    }

    /**
     * When the song was merged into another one, this gives the other one.
     *
     * @throws StorageException
     */
    public function find(string $id): ?Song
    {
        $song = $this->storage->find($id);
        $passed = [];

        while ($song?->mergedInto !== null) {
            if (isset($passed[$song->id])) {
                throw new StorageException('These songs were merged into each other. The database is damaged.');
            }

            $passed[$song->id] = true;
            $song = $this->storage->find($song->mergedInto);
        }

        return $song;
    }

    /**
     * The newest songs first.
     *
     * @param string $text Words that must be in the artist or title. Only the first eight are used.
     * @param int $limit From 1 to 500.
     * @param string|null $olderThan The `next` of the page before.
     *
     * @throws InvalidArgumentException when the limit is out of range, or `olderThan` cannot be an ID
     * @throws StorageException
     */
    public function search(string $text = '', ?SongStatus $status = null, int $limit = 50, ?string $olderThan = null): SongPage
    {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException('The limit must be from 1 to 500.');
        }

        if ($olderThan !== null && (! mb_check_encoding($olderThan, 'UTF-8') || str_contains($olderThan, "\0"))) {
            throw new InvalidArgumentException('`olderThan` must be the ID of a song.');
        }

        $words = array_slice(array_unique(explode(' ', PlainText::from(CleanText::from($text) ?? ''))), 0, self::MOST_WORDS);
        $songs = $this->storage->search(implode(' ', $words), $status, $limit + 1, $olderThan);
        $page = array_slice($songs, 0, $limit);

        return new SongPage($page, count($songs) > $limit ? array_last($page)?->id : null);
    }

    /**
     * The IDs that lead to the songs with these words, to find what your app saved with them, such as plays.
     *
     * Those of songs that were merged into them are included, because your app can have those too.
     *
     * @param string $text Words that must be in the artist or title. Only the first eight are used.
     * @param int $limit From 1 to 500 songs, the newest first.
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException when the limit is out of range
     * @throws StorageException
     */
    public function searchIds(string $text, int $limit = 500): array
    {
        $songs = $this->search($text, limit: $limit)->songs;

        return array_column([...$songs, ...$this->mergedInto($songs)], 'id');
    }

    /**
     * Looks up songs that are new, were not found before, or were found a while ago.
     *
     * This uses the network, and can take several seconds for each song. Run it in the background. Several
     * processes can do this at the same time. A lookup that fails is logged, and that song is tried again later.
     *
     * @param int $limit The most songs to look up now.
     *
     * @return list<Song> The songs that were looked up, as they are now.
     *
     * @throws StorageException
     */
    public function lookUpDue(int $limit = 20): array
    {
        $songs = [];

        while (count($songs) < $limit) {
            $song = $this->storage->lock(function (): ?Song {
                $song = $this->storage->due($this->now());

                return $song === null ? null : $this->claim($song);
            });

            if ($song === null) {
                break;
            }

            $songs[] = $this->complete($song);
        }

        return $songs;
    }

    /**
     * Looks one song up right away, even when it is not due.
     *
     * @throws SongNotFoundException
     * @throws StorageException
     */
    public function lookUp(string $id): Song
    {
        return $this->complete($this->storage->lock(fn(): Song => $this->claim($this->get($id))));
    }

    /**
     * Sets what a person knows better. Lookups never change it again.
     *
     * Null leaves a value as it is. Empty text removes an album, label or ISRC, and 0 removes a length. Correcting the artist confirms the
     * title, and the other way around. When that makes it another song, what was found is removed, and it is looked up
     * again. Another ISRC or length only leads to a new lookup. When the library already has that song, the two become one.
     *
     * @param float|null $duration The length of the song in seconds.
     *
     * @return Song The song as it is now. Its ID can be another one.
     *
     * @throws SongNotFoundException
     * @throws InvalidArgumentException when the artist or title is empty, or the ISRC or length is not valid
     * @throws StorageException
     */
    public function correct(
        string $id,
        ?string $artist = null,
        ?string $title = null,
        ?string $album = null,
        ?string $label = null,
        ?string $isrc = null,
        ?float $duration = null,
    ): Song {
        $values = [];

        foreach (['artist' => $artist, 'title' => $title] as $field => $value) {
            if ($value !== null) {
                $values[$field] = CleanText::from($value) ?? throw new InvalidArgumentException("The {$field} is empty.");
            }
        }

        foreach (['album' => $album, 'label' => $label] as $field => $value) {
            if ($value !== null) {
                $values[$field] = CleanText::from($value);
            }
        }

        if ($isrc !== null) {
            $values['isrc'] = trim($isrc) === '' ? null : new IsrcParser()->parse($isrc) ?? throw new InvalidArgumentException('The ISRC is not valid.');
        }

        if ($duration !== null) {
            $values['duration'] = abs($duration) < 0.001 ? null : Duration::from($duration) ?? throw new InvalidArgumentException('The length is not valid.');
        }

        return $this->storage->lock(function () use ($id, $values): Song {
            $song = $this->get($id);

            if (isset($values['artist']) || isset($values['title'])) {
                $values += ['artist' => $song->artist, 'title' => $song->title];
            }

            $corrected = $song->correctedWith($values);

            if (SongKey::forSong($corrected) !== SongKey::forSong($song)) {
                $corrected = $corrected->startedOver($this->now());
            } elseif ([$corrected->isrc, $corrected->duration] !== [$song->isrc, $song->duration]) {
                // It can lead to a better match.
                $corrected = $corrected->dueAt($this->now());
            }

            $this->forgetFoundKeys($song, $corrected);

            $this->storage->save($corrected);
            // When it was joined with a song that was corrected before, the newest correction wins.
            $result = $this->joinedWithSame($corrected, evenIfCorrected: true)->correctedWith($values);
            $this->storage->save($result);

            return $result;
        });
    }

    /**
     * Joins two entries that are the same song. The ID of the duplicate keeps working.
     *
     * @return Song The one that stays, with what the duplicate knew and it did not.
     *
     * @throws SongNotFoundException
     * @throws InvalidArgumentException when they are the same entry already
     * @throws StorageException
     */
    public function merge(string $duplicateId, string $intoId): Song
    {
        if ($this->get($duplicateId)->id === $this->get($intoId)->id) {
            throw new InvalidArgumentException('These are the same song already.');
        }

        return $this->storage->lock(function () use ($duplicateId, $intoId): Song {
            [$duplicate, $song] = [$this->get($duplicateId), $this->get($intoId)];

            // Another process may have merged them in the meantime.
            return $duplicate->id === $song->id ? $song : $this->join($duplicate, $song);
        });
    }

    /**
     * Undoes a merge. Give the ID of the song that disappeared.
     *
     * Its names lead to it again. The other song forgets what it may have taken over, and both are looked up again. A
     * lookup never joins them again, because a person said that they are different. Songs that were merged into this one
     * before stay with it.
     *
     * @return Song The one that is on its own again.
     *
     * @throws SongNotFoundException
     * @throws InvalidArgumentException when it was not merged
     * @throws StorageException
     */
    public function split(string $id): Song
    {
        $merged = $this->storage->find($id) ?? throw $this->notFound();

        if ($merged->mergedInto === null) {
            throw new InvalidArgumentException('This song was not merged.');
        }

        return $this->storage->lock(function () use ($id, $merged): Song {
            $other = $this->get($id);

            // Another process may have split them in the meantime.
            if ($other->id === $merged->id) {
                return $other;
            }

            $now = $this->now();
            $family = $this->withMerged($merged);
            $song = $merged->separated($now);
            $rest = $other->withoutDetailsOf($merged, $now);
            $this->storage->save($song);
            $this->storage->save($rest);
            $own = [...$this->keys($song), ...array_merge(...array_map($this->keys(...), $family))];

            foreach (array_unique($own) as $key) {
                if (! in_array($key, $this->keys($rest), true)) {
                    $this->storage->removeKey($key, $rest->id);
                }

                $this->share($key, $song);
            }

            return $song;
        });
    }

    /**
     * @return list<Song> The song, and all that were merged into it.
     */
    private function withMerged(Song $song): array
    {
        return [$song, ...$this->mergedInto([$song])];
    }

    /**
     * @param list<Song> $songs
     *
     * @return list<Song> All that were merged into these, also by way of another one.
     */
    private function mergedInto(array $songs): array
    {
        $merged = [];

        while ($songs !== []) {
            $songs = $this->storage->findMerged(array_column($songs, 'id'));
            array_push($merged, ...$songs);
        }

        return $merged;
    }

    /**
     * @return list<string> What a song should be found by.
     */
    private function keys(Song $song): array
    {
        $isrc = $song->isrcToLookUp();

        return [
            SongKey::forNames($song->originalArtist, $song->originalTitle),
            SongKey::forSong($song),
            ...($isrc === null ? [] : [SongKey::forIsrc($isrc)]),
        ];
    }

    private function known(SongReport $report): ?Song
    {
        $sameNames = $this->storage->findByKey(SongKey::forNames($report->artist, $report->title));
        $sameIsrc = array_filter(
            $report->isrc === null ? [] : $this->storage->findByKey(SongKey::forIsrc($report->isrc)),
            fn(Song $song): bool => $this->names->hasNames($song, $report->artist, $report->title),
        );
        $ids = array_column($sameIsrc, 'id');

        return array_find($sameNames, static fn(Song $song): bool => in_array($song->id, $ids, true))
            ?? $this->closestInLength($sameNames, $report->duration)
            ?? array_first($sameIsrc)
            // There is no room for another one.
            ?? (count($sameNames) >= self::MOST_PER_KEY ? array_first($sameNames) : null);
    }

    /**
     * @param list<Song> $songs
     */
    private function closestInLength(array $songs, ?float $duration): ?Song
    {
        if ($duration === null) {
            // One that a service or a person knows is more likely than one that was only reported.
            return array_find($songs, static fn(Song $song): bool => $song->status === SongStatus::Found || $song->correctedFields !== []) ?? array_first($songs);
        }

        $fitting = array_filter($songs, fn(Song $song): bool => $this->isSameLength($song->duration, $duration));
        // One without a length comes last, because it could be any version.
        usort($fitting, static fn(Song $a, Song $b): int => abs(($a->duration ?? INF) - $duration) <=> abs(($b->duration ?? INF) - $duration));

        return array_first($fitting);
    }

    private function isSameLength(?float $first, ?float $second): bool
    {
        return $first === null || $second === null || abs($first - $second) <= $this->config->lengthTolerance;
    }

    /**
     * Lets a song be found by a key, unless too many have it already.
     */
    private function share(string $key, Song $song): void
    {
        if (count($this->storage->findByKey($key)) < self::MOST_PER_KEY) {
            $this->storage->addKey($key, $song->id);
        }
    }

    private function claim(Song $song): Song
    {
        $song = $song->dueAt($this->now()->modify(self::LOOKUP_TIME));
        $this->storage->save($song);

        return $song;
    }

    /**
     * Looks a claimed song up, and saves what was found.
     */
    private function complete(Song $claimed): Song
    {
        // This can take a while, so nothing is locked here.
        $result = $this->result($claimed);

        try {
            return $this->saved($claimed, $result);
        } catch (StorageException $exception) {
            // When the database is down, this fails too. Otherwise only this result could not be saved.
            $song = $this->saved($claimed, $this->nothing(['storage' => 'The result could not be saved.']));
            $this->logger->error('What was found about song {song} could not be saved.', ['song' => $claimed->id, 'exception' => $exception]);

            return $song;
        }
    }

    private function saved(Song $claimed, LookupResult $result): Song
    {
        return $this->storage->lock(function () use ($claimed, $result): Song {
            $song = $this->get($claimed->id);

            // Someone corrected, merged or claimed it in the meantime, so this result can be about another song.
            if ($song->id !== $claimed->id || $this->nameKey($song) !== $this->nameKey($claimed) || ! $this->isClaimed($song, $claimed)) {
                return $song;
            }

            $now = $this->now();

            if ($result->confidence > 0.0) {
                $found = $song->found($result, $now);
                $found = $found->dueAt($result->problems === [] ? $this->refreshAt($found, $now) : $this->afterProblem($song, $now));

                // The match before this one was wrong.
                if (SongKey::forSong($found) !== SongKey::forSong($song)) {
                    $this->forgetFoundKeys($song, $found);
                }

                $song = $found;
                $this->storage->save($song);

                return $result->confidence >= self::SURE ? $this->joinedWithSame($song, evenIfCorrected: false) : $song;
            }

            $song = match (true) {
                $result->problems !== [] => $song->notAnswered($now, $this->afterProblem($song, $now)),
                $song->status === SongStatus::Found => $song->notFound($now, $this->refreshAt($song, $now)),
                default => $song->notFound($now, $this->inDays($now, $this->retryDays($song->misses))),
            };
            $this->storage->save($song);

            return $song;
        });
    }

    /**
     * One lookup that goes wrong should not stop the others. A result about another song counts as nothing.
     */
    private function result(Song $song): LookupResult
    {
        $result = $this->answer($song);
        $isAbout = $this->isAbout($song, $result);
        $usable = $isAbout ? $result : $this->nothing($result->problems);

        if ($song->isrcToLookUp() === null || $song->isCorrected('isrc') || ($isAbout && ! $this->doubtsIsrc($song, $result))) {
            return $usable;
        }

        // It may have been reported with another song's ISRC. The names can still find the right one.
        $again = $this->answer($song->withoutIsrc());

        return $again->confidence > 0.0 && $this->isAbout($song, $again) ? $again : $usable;
    }

    /**
     * Whether nothing was found with the ISRC of a song, or only recordings that have another one.
     */
    private function doubtsIsrc(Song $song, LookupResult $result): bool
    {
        if ($result->confidence <= 0.0) {
            // When a service is down, the song is tried again soon anyway.
            return $result->problems === [];
        }

        $isrcs = array_merge(...array_map(static fn(TrackMatch $match): array => $match->candidate->isrcs, $result->matches));

        return $isrcs !== [] && ! in_array($song->isrcToLookUp(), $isrcs, true);
    }

    private function answer(Song $song): LookupResult
    {
        try {
            $result = $this->finder->find($song);
        } catch (Throwable $exception) {
            $this->logger->error('The lookup of song {song} failed.', ['song' => $song->id, 'exception' => $exception]);

            return $this->nothing(['finder' => 'The lookup failed.']);
        }

        foreach ($result->problems as $source => $problem) {
            // Services choose these texts, so they could fake lines in a log.
            $this->logger->warning('{source} could not answer about song {song}: {problem}', [
                'source' => CleanText::from("{$source}"),
                'song' => $song->id,
                'problem' => CleanText::from($problem),
            ]);
        }

        return $result;
    }

    private function isAbout(Song $song, LookupResult $result): bool
    {
        if (! is_finite($result->confidence)) {
            return false;
        }

        // What a person typed is trusted, and so is the song that it leads to.
        if ($result->confidence <= 0.0 || ($song->isCorrected('isrc') && $song->isrc !== null)) {
            return true;
        }

        return $this->names->isTitle($song->titleToLookUp(), $result->track->displayTitle ?? $song->titleToLookUp())
            && $this->names->isLikelyArtist($song->artistToLookUp(), $result->track->displayArtist ?? $song->artistToLookUp());
    }

    /**
     * @param array<string, string> $problems
     */
    private function nothing(array $problems = []): LookupResult
    {
        $nothing = new TrackProfile(artist: null, title: null, album: null, displayArtist: null, displayTitle: null);

        return new LookupResult(track: $nothing, original: $nothing, country: '', problems: $problems);
    }

    private function isClaimed(Song $song, Song $claimed): bool
    {
        return $song->nextLookUpAt !== null && $claimed->nextLookUpAt !== null
            && UtcTime::between($song->nextLookUpAt, $claimed->nextLookUpAt) === 0.0;
    }

    /**
     * Lets the song be found by its better names too, and joins it with other entries that turn out to be the same.
     */
    private function joinedWithSame(Song $song, bool $evenIfCorrected): Song
    {
        $keys = $song->isrc === null ? [] : [SongKey::forIsrc($song->isrc)];
        $keys[] = SongKey::forSong($song);

        foreach ($keys as $key) {
            foreach ($this->storage->findByKey($key) as $other) {
                $canJoin = $evenIfCorrected || $song->correctedFields === [] || $other->correctedFields === [];

                if ($other->id !== $song->id && $canJoin && $this->isSameSong($song, $other)) {
                    // The one that a person corrected stays, or else the oldest.
                    $isFirst = [$song->correctedFields === [], $song->id] < [$other->correctedFields === [], $other->id];
                    $song = $isFirst ? $this->join($other, $song) : $this->join($song, $other);
                }
            }

            $this->share($key, $song);
        }

        return $song;
    }

    private function isSameSong(Song $song, Song $other): bool
    {
        return $this->isSameLength($song->duration, $other->duration) && $this->names->isSame($song, $other);
    }

    /**
     * After a wrong match, the names and ISRC that were found belong to another song.
     */
    private function forgetFoundKeys(Song $before, Song $now): void
    {
        $oldKey = SongKey::forSong($before);

        if (! in_array($oldKey, [SongKey::forSong($now), SongKey::forNames($now->originalArtist, $now->originalTitle)], true)) {
            $this->storage->removeKey($oldKey, $before->id);
        }

        foreach (array_diff(array_filter([$before->isrc, $before->reportedIsrc], is_string(...)), [$now->isrc, $now->isrcToLookUp()]) as $isrc) {
            $this->storage->removeKey(SongKey::forIsrc($isrc), $before->id);
        }
    }

    private function join(Song $duplicate, Song $song): Song
    {
        $song = $song->combinedWith($duplicate);
        $this->storage->save($song);
        $this->storage->save($duplicate->mergedInto($song->id));
        $this->storage->moveKeys($duplicate->id, $song->id);

        return $song;
    }

    private function nameKey(Song $song): string
    {
        return SongKey::forNames($song->artistToLookUp(), $song->titleToLookUp());
    }

    /**
     * The first moment that one of the services wants its data to be refreshed.
     */
    private function refreshAt(Song $song, DateTimeImmutable $now): DateTimeImmutable
    {
        $days = array_intersect_key($this->config->refreshAfterDaysBySource, array_flip(array_map(strtolower(...), $song->sources())));

        return $this->inDays($now, min([$this->config->refreshAfterDays, ...array_values($days)]));
    }

    private function retryDays(int $misses): int
    {
        return min($this->config->longestRetryDays, $this->config->retryAfterDays * 4 ** min($misses, 10));
    }

    /**
     * An hour at first, and then twice as long every time, so that a service that stays down is not asked all day.
     */
    private function afterProblem(Song $song, DateTimeImmutable $now): DateTimeImmutable
    {
        return UtcTime::add($now, min(self::LONGEST_PROBLEM_WAIT, self::SHORTEST_PROBLEM_WAIT * 2 ** min($song->failures, 10)));
    }

    private function inDays(DateTimeImmutable $now, int $days): DateTimeImmutable
    {
        return $now->modify("+{$days} days");
    }

    private function get(string $id): Song
    {
        return $this->find($id) ?? throw $this->notFound();
    }

    private function notFound(): SongNotFoundException
    {
        return new SongNotFoundException('There is no song with this ID.');
    }

    private function now(): DateTimeImmutable
    {
        return UtcTime::from($this->clock->now());
    }

    /**
     * A UUIDv7. These sort by the time they were made.
     */
    private function newId(DateTimeImmutable $now): string
    {
        $random = random_bytes(10);
        $random[0] = chr(ord($random[0]) & 0x0F | 0x70);
        $random[2] = chr(ord($random[2]) & 0x3F | 0x80);
        $hex = str_pad(dechex((int) $now->format('Uv')), 12, '0', STR_PAD_LEFT) . bin2hex($random);

        return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)]);
    }
}
