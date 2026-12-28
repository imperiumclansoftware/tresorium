<?php

declare(strict_types=1);

namespace App\Item;

use App\Entity\Series;
use App\Support\Row;
use Doctrine\DBAL\Connection;

/**
 * Séries avec leurs tomes possédés, souhaités et manquants.
 * Manquant = numéro entre 1 et le nombre de tomes parus (à défaut, le plus grand tome possédé), ni possédé ni souhaité.
 *
 * @phpstan-type SeriesRow array{id: string, kind: string, name: string, total: ?int, items: int, owned: list<int>, wished: list<int>, missing: list<int>, coverId: ?string}
 */
final readonly class SeriesReader
{
    private const string SQL = <<<'SQL'
        SELECT s.id, s.kind, s.name, s.total,
               COUNT(i.id) FILTER (WHERE i.status = 'owned') AS items,
               COALESCE(json_agg(DISTINCT i.volume) FILTER (WHERE i.status = 'owned' AND i.volume IS NOT NULL), '[]') AS owned,
               COALESCE(json_agg(DISTINCT i.volume) FILTER (WHERE i.status = 'wished' AND i.volume IS NOT NULL), '[]') AS wished,
               (SELECT p.id FROM photo p JOIN item c ON c.id = p.item_id WHERE c.series_id = s.id ORDER BY c.volume NULLS LAST, p.position, p.id LIMIT 1) AS cover
        FROM series s LEFT JOIN item i ON i.series_id = s.id
        %s
        GROUP BY s.id ORDER BY s.name_key
        SQL;

    public function __construct(private Connection $db)
    {
    }

    /** @return list<SeriesRow> */
    public function all(): array
    {
        return array_map(self::row(...), $this->db->fetchAllAssociative(\sprintf(self::SQL, '')));
    }

    /** @return SeriesRow */
    public function one(Series $series): array
    {
        $row = $this->db->fetchAssociative(\sprintf(self::SQL, 'WHERE s.id = ?'), [(string) $series->getId()]);

        return self::row(false === $row ? [] : $row);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return SeriesRow
     */
    private static function row(array $row): array
    {
        $owned = self::ints(Row::str($row, 'owned'));
        $wished = self::ints(Row::str($row, 'wished'));
        $total = isset($row['total']) ? Row::int($row, 'total') : null;
        $last = $total ?? max([0, ...$owned]);
        $cover = Row::str($row, 'cover');

        return [
            'id' => Row::str($row, 'id'),
            'kind' => Row::str($row, 'kind'),
            'name' => Row::str($row, 'name'),
            'total' => $total,
            'items' => Row::int($row, 'items'),
            'owned' => $owned,
            'wished' => $wished,
            'missing' => $last < 1 ? [] : array_values(array_diff(range(1, $last), $owned, $wished)),
            'coverId' => '' === $cover ? null : $cover,
        ];
    }

    /** @return list<int> */
    private static function ints(string $json): array
    {
        $values = json_decode($json, true);
        $ints = array_filter(\is_array($values) ? $values : [], \is_int(...));
        sort($ints);

        return $ints;
    }
}
