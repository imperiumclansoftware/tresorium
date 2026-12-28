<?php

declare(strict_types=1);

namespace App\Support;

/** Codes-barres EAN-13 / EAN-8 / UPC-A et ISBN, ramenés à une seule écriture pour repérer les doublons. */
final class Barcode
{
    /** Renvoie le code normalisé (13 ou 8 chiffres), ou null si la clé de contrôle est fausse. */
    public static function normalize(string $raw): ?string
    {
        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $raw));
        if (1 === preg_match('/^\d{9}[\dX]$/', $code)) {
            return self::fromIsbn10($code);
        }
        if (1 !== preg_match('/^(\d{8}|\d{12}|\d{13})$/', $code)) {
            return null;
        }
        // UPC-A (12 chiffres) = EAN-13 commençant par 0.
        $code = 12 === \strlen($code) ? '0'.$code : $code;

        return self::checkDigit(substr($code, 0, -1)) === (int) substr($code, -1) ? $code : null;
    }

    public static function isIsbn(string $code): bool
    {
        return 13 === \strlen($code) && (str_starts_with($code, '978') || str_starts_with($code, '979'));
    }

    private static function fromIsbn10(string $code): ?string
    {
        $sum = 0;
        for ($i = 0; $i < 10; ++$i) {
            $sum += (10 - $i) * ('X' === $code[$i] ? 10 : (int) $code[$i]);
        }
        $body = '978'.substr($code, 0, 9);

        return 0 === $sum % 11 ? $body.self::checkDigit($body) : null;
    }

    private static function checkDigit(string $body): int
    {
        $sum = 0;
        foreach (str_split(strrev($body)) as $i => $digit) {
            $sum += (int) $digit * (0 === $i % 2 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }
}
