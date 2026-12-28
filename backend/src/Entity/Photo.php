<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Une photo d'un objet ; la première sert de couverture. Les fichiers (nommés par l'UUID) sont gérés par PhotoStorage. */
#[ORM\Entity]
#[ORM\Index(name: 'photo_item_position', columns: ['item_id', 'position'])]
class Photo
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column]
    private \DateTimeImmutable $fetchedAt;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'photos')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Item $item,
        #[ORM\Column(type: 'smallint')]
        private int $position,
        /** Adresse d'origine d'une couverture téléchargée (TMDB impose de la renouveler), null pour une photo personnelle. */
        #[ORM\Column(length: 500, nullable: true)]
        private ?string $sourceUrl = null,
    ) {
        $this->id = Uuid::v7();
        $this->fetchedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getItem(): Item
    {
        return $this->item;
    }

    public function getSourceUrl(): ?string
    {
        return $this->sourceUrl;
    }

    public function moveTo(int $position): void
    {
        $this->position = $position;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function refreshed(): void
    {
        $this->fetchedAt = new \DateTimeImmutable();
    }

    public function getFetchedAt(): \DateTimeImmutable
    {
        return $this->fetchedAt;
    }
}
