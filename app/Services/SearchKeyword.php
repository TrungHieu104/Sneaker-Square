<?php

namespace App\Services;

use Normalizer;

/**
 * What a shopper typed, in the one form it is searched and counted by. The same
 * words can arrive with a stray space or with their accents as separate
 * characters, and both miss a LIKE against the shop's own spelling. Emoji name
 * no product, and the database's three-byte charset would keep them as "?".
 */
class SearchKeyword
{
    public static function clean(?string $raw): string
    {
        $text = strip_tags((string) $raw);
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        $text = preg_replace('/[\x{10000}-\x{10FFFF}\p{So}\p{Cf}\x{FE00}-\x{FE0F}]/u', '', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * For the report, which groups by keyword: case-blind, and also clean for
     * rows logged before clean() did this, whose emoji reached here as a lone "?".
     */
    public static function forReport(?string $raw): string
    {
        $text = preg_replace('/(?<!\S)\?+(?!\S)/u', '', self::clean($raw)) ?? '';

        return mb_strtolower(self::clean($text));
    }
}
