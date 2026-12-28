<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\DuplicateQuery;
use App\Dto\ItemQuery;
use App\Entity\Item;
use App\Enum\ItemKind;
use App\Support\Barcode;
use App\Support\Text;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** @extends ServiceEntityRepository<Item> */
class ItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Item::class);
    }

    /** @return array{total: int, items: list<Item>} */
    public function search(ItemQuery $query): array
    {
        $qb = $this->base()->where('i.status = :status')->setParameter('status', $query->status);
        // Chaque mot doit apparaître, dans n'importe quel ordre. La clé ne contient que [a-z0-9 ] : aucun joker LIKE.
        foreach (array_filter(explode(' ', Text::key($query->q)), static fn (string $w): bool => '' !== $w) as $n => $word) {
            $qb->andWhere("i.searchText LIKE :w$n")->setParameter("w$n", "%$word%");
        }
        if (null !== $query->kind) {
            $qb->andWhere('i.kind = :kind')->setParameter('kind', $query->kind);
        }
        if (null !== $query->location) {
            $qb->andWhere('i.location = :location')->setParameter('location', Uuid::fromString($query->location), UuidType::NAME);
        }
        if ($query->noLocation) {
            $qb->andWhere('i.location IS NULL');
        }
        if ($query->noSupport) {
            $qb->andWhere("((i.kind IN (:withSupport) AND COALESCE(JSON_TEXT(i.details, 'support'), '') = '') OR (i.kind = :withPlatform AND COALESCE(JSON_TEXT(i.details, 'platform'), '') = ''))")
                ->setParameter('withSupport', [ItemKind::Video, ItemKind::Music])->setParameter('withPlatform', ItemKind::Game);
        }
        if (null !== $query->series) {
            $qb->andWhere('i.series = :series')->setParameter('series', Uuid::fromString($query->series), UuidType::NAME);
        }
        if ($query->lent) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\Loan ol WHERE ol.item = i AND ol.returnedOn IS NULL)');
        }
        match ($query->sort) {
            'recent' => $qb->orderBy('i.createdAt', 'DESC'),
            'value' => $qb->addSelect('COALESCE(i.valueCents, i.priceCents, -1) AS HIDDEN worth')->orderBy('worth', 'DESC'),
            'year' => $qb->addSelect('COALESCE(i.year, 0) AS HIDDEN y')->orderBy('y', 'DESC'),
            // Les tomes d'une série restent groupés et dans l'ordre.
            default => $qb->addSelect('COALESCE(s.nameKey, i.titleKey) AS HIDDEN grp')->orderBy('grp', 'ASC')->addOrderBy('i.volume', 'ASC')->addOrderBy('i.titleKey', 'ASC'),
        };
        $qb->addOrderBy('i.id', 'DESC')->setFirstResult(($query->page - 1) * ItemQuery::PAGE_SIZE)->setMaxResults(ItemQuery::PAGE_SIZE);
        /** @var Paginator<Item> $page */
        $page = new Paginator($qb->getQuery(), false);

        return ['total' => \count($page), 'items' => array_values(iterator_to_array($page))];
    }

    /** @return list<Item> même code-barres, même numéro de set, ou même titre et même tome dans la famille */
    public function duplicates(DuplicateQuery $query): array
    {
        $qb = $this->base()->setMaxResults(5);
        $any = $qb->expr()->orX();
        $barcode = Barcode::normalize($query->barcode);
        if (null !== $barcode) {
            $any->add('i.barcode = :barcode');
            $qb->setParameter('barcode', $barcode);
        }
        if (null !== $query->kind) {
            $title = Text::key($query->title);
            if ('' !== $title) {
                $any->add('i.kind = :kind AND i.titleKey = :title AND '.(null === $query->volume ? 'i.volume IS NULL' : 'i.volume = :volume'));
                $qb->setParameter('title', $title)->setParameter('kind', $query->kind);
                if (null !== $query->volume) {
                    $qb->setParameter('volume', $query->volume);
                }
            }
            if ('' !== trim($query->reference)) {
                $any->add("i.kind = :kind AND LOWER(i.reference) = :reference AND i.reference <> ''");
                $qb->setParameter('reference', mb_strtolower(trim($query->reference)))->setParameter('kind', $query->kind);
            }
        }
        if (0 === $any->count()) {
            return [];
        }
        /** @var list<Item> $items */
        $items = $qb->where($any)->orderBy('i.status', 'ASC')->getQuery()->getResult();

        return $items;
    }

    private function base(): QueryBuilder
    {
        return $this->createQueryBuilder('i')->leftJoin('i.series', 's')->addSelect('s')->leftJoin('i.location', 'l')->addSelect('l');
    }
}
