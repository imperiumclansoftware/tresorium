<?php

declare(strict_types=1);

namespace App\Support;

final class Text
{
    /** Clé de recherche : minuscules, sans accents ni ponctuation (« Astérix, le Gaulois » → « asterix le gaulois »). */
    public static function key(string $text): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', false === $ascii ? mb_strtolower($text) : $ascii));
    }

    public static function limit(string $text, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, $max);
    }
}
