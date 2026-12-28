<?php

declare(strict_types=1);

namespace AmpedRadio\SongLibrary\Song;

use Normalizer;

/**
 * Reduces names to plain words, so that case, accents and punctuation make no difference.
 */
final readonly class PlainText
{
    public static function from(string $text): string
    {
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        $text = mb_strtolower(is_string($decomposed) ? $decomposed : $text);
        $plain = preg_replace(['/\p{Mn}+/u', '/[\'’`.]/u', '/[^\p{L}\p{N}]+/u'], ['', '', ' '], str_replace('&', ' and ', $text)) ?? $text;
        $plain = trim($plain);

        // Some names are nothing but symbols, such as "!!!".
        return $plain === '' ? trim($text) : $plain;
    }
}
