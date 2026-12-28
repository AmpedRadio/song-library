<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Tests\Unit\Song;

use AmpedRadio\SongLibrary\Song\SongKey;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SongKeyTest extends TestCase
{
    #[Test]
    #[TestWith(['BEATLES', 'help'])]
    #[TestWith(['The Beatles', 'Help! (2009 Remaster)'])]
    #[TestWith(['The Beatles', 'Help! - Remastered'])]
    #[TestWith(['the  beatles', 'Hélp'])]
    #[TestWith(['The Beatles feat. Someone', 'Help! (ft. Another)'])]
    #[TestWith(['The Beatles', "He\u{0301}lp"])]
    public function it_sees_the_same_song(string $artist, string $title): void
    {
        self::assertSame(SongKey::forNames('The Beatles', 'Help!'), SongKey::forNames($artist, $title));
    }

    #[Test]
    #[TestWith(['Santana', 'Smooth (Live)'])]
    #[TestWith(['Santana', 'Smooth (Acoustic)'])]
    #[TestWith(['Santana', 'Smooth (Remix)'])]
    #[TestWith(['Santana', 'Smooth 2'])]
    #[TestWith(['Santana Smooth', ''])]
    #[TestWith(['Someone Else', 'Smooth'])]
    public function it_sees_another_song(string $artist, string $title): void
    {
        self::assertNotSame(SongKey::forNames('Santana', 'Smooth'), SongKey::forNames($artist, $title));
    }

    #[Test]
    public function it_tells_remixes_apart(): void
    {
        self::assertNotSame(SongKey::forNames('Robyn', 'Honey (Avalon Remix)'), SongKey::forNames('Robyn', 'Honey (Joe Goddard Remix)'));
        self::assertSame(SongKey::forNames('Robyn', 'Honey (Avalon Remix)'), SongKey::forNames('Robyn', 'Honey - Avalon remix'));
    }

    #[Test]
    #[TestWith(['!!!', '???'])]
    #[TestWith(['Кино', '夜に駆ける'])]
    #[TestWith(['ハハ', 'パパ'])]
    #[TestWith(['दिन', 'दून'])]
    #[TestWith(['ใกล้', 'ใกล'])]
    public function it_keeps_names_without_latin_letters_apart(string $first, string $second): void
    {
        self::assertNotSame(SongKey::forNames($first, 'Title'), SongKey::forNames($second, 'Title'));
        self::assertNotSame(SongKey::forNames('Artist', $first), SongKey::forNames('Artist', $second));
    }
}
