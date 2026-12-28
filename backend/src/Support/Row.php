<?php

declare(strict_types=1);

namespace App\Support;

/** Lecture typée d'une ligne SQL ou d'un JSON externe : une valeur d'un autre type est traitée comme absente. */
final class Row
{
    /** @param array<mixed> $row */
    public static function int(array $row, string|int $key): int
    {
        $value = $row[$key] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }

    /** @param array<mixed> $row */
    public static function str(array $row, string|int $key): string
    {
        $value = $row[$key] ?? null;

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param array<mixed> $row
     *
     * @return array<mixed>
     */
    public static function arr(array $row, string|int $key): array
    {
        $value = $row[$key] ?? null;

        return \is_array($value) ? $value : [];
    }

    /**
     * Liste d'objets.
     *
     * @param array<mixed> $row
     *
     * @return list<array<mixed>>
     */
    public static function rows(array $row, string|int $key): array
    {
        return array_values(array_filter(self::arr($row, $key), \is_array(...)));
    }
}
