<?php

declare(strict_types=1);

namespace App\Item;

use App\Dto\ItemInput;
use App\Entity\Item;
use App\Entity\Location;
use App\Entity\Series;
use App\Enum\ItemKind;
use App\Photo\PhotoStorage;
use App\Repository\ItemRepository;
use App\Support\InvalidPayload;
use App\Support\PayloadMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/** Création, modification et suppression d'un objet, avec sa série (créée au besoin, retirée quand elle se vide). */
final readonly class ItemSaver
{
    public function __construct(
        private EntityManagerInterface $em,
        private PayloadMapper $mapper,
        private ItemRepository $items,
        private PhotoStorage $photos,
    ) {
    }

    public function save(?Item $item, ItemInput $input): Item
    {
        $item ??= new Item($input->kind);
        if ($item->getKind() !== $input->kind) {
            throw new InvalidPayload('La famille d’un objet ne change pas : supprimez-le puis recréez-le.');
        }
        $details = $this->mapper->clean($input->details, $input->kind->detailsClass());
        $location = null;
        if (null !== $input->locationId) {
            $location = $this->em->find(Location::class, Uuid::fromString($input->locationId)) ?? throw new InvalidPayload('Ce rangement n’existe plus.');
        }
        $previous = $item->getSeries();
        $item->apply($input, $details, $this->series($input->kind, trim($input->seriesName)), $location);
        $this->em->persist($item);
        $this->em->flush();
        if ($previous !== $item->getSeries()) {
            $this->dropIfEmpty($previous);
        }

        return $item;
    }

    public function delete(Item $item): void
    {
        $series = $item->getSeries();
        $photoIds = array_map(static fn ($photo): Uuid => $photo->getId(), $item->getPhotos()->toArray());
        $this->em->remove($item);
        $this->em->flush();
        // Fichiers après la base : un échec laisse un fichier orphelin, jamais une fiche sans image.
        foreach ($photoIds as $id) {
            $this->photos->delete($id);
        }
        $this->dropIfEmpty($series);
    }

    private function series(ItemKind $kind, string $name): ?Series
    {
        if ('' === $name) {
            return null;
        }
        $series = $this->em->getRepository(Series::class)->findOneBy(['kind' => $kind, 'nameKey' => Series::key($name)]);
        if (null === $series) {
            $series = new Series($kind, $name);
            $this->em->persist($series);
        }

        return $series;
    }

    private function dropIfEmpty(?Series $series): void
    {
        if (null !== $series && 0 === $this->items->count(['series' => $series])) {
            $this->em->remove($series);
            $this->em->flush();
        }
    }
}
