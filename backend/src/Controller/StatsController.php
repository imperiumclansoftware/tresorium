<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ItemQuery;
use App\Entity\Item;
use App\Enum\ItemStatus;
use App\Repository\ItemRepository;
use App\Support\Row;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class StatsController extends AbstractController
{
    private const int RECENT = 12;

    /** Valeur = estimation, sinon prix d'achat ; les objets sans aucun montant sont comptés à part, jamais estimés à 0. */
    #[Route('/api/stats', name: 'stats', methods: ['GET'])]
    public function stats(Connection $db, ItemRepository $items): JsonResponse
    {
        $kinds = $db->fetchAllAssociative(<<<'SQL'
            SELECT kind, SUM(quantity) AS count,
                   COALESCE(SUM(COALESCE(value_cents, price_cents)::bigint * quantity), 0) AS cents,
                   COALESCE(SUM(quantity) FILTER (WHERE value_cents IS NULL AND price_cents IS NULL), 0) AS unpriced
            FROM item WHERE status = 'owned' GROUP BY kind
            SQL);
        $loans = $db->fetchAssociative('SELECT COUNT(*) AS open, COUNT(*) FILTER (WHERE due_on < CURRENT_DATE) AS late FROM loan WHERE returned_on IS NULL');
        $recent = \array_slice($items->search(new ItemQuery(sort: 'recent'))['items'], 0, self::RECENT);

        return $this->json([
            'kinds' => array_map(static fn (array $row): array => [
                'kind' => Row::str($row, 'kind'), 'count' => Row::int($row, 'count'), 'value' => Row::int($row, 'cents') / 100, 'unpriced' => Row::int($row, 'unpriced'),
            ], $kinds),
            'wished' => $items->count(['status' => ItemStatus::Wished]),
            'loans' => ['open' => Row::int($loans ?: [], 'open'), 'late' => Row::int($loans ?: [], 'late')],
            'recent' => array_map(static fn (Item $i): array => $i->toSummary(), $recent),
        ]);
    }
}
