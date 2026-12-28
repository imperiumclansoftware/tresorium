<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ItemKind;
use App\Support\Text;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Une série d'une famille : ses tomes sont les objets qui portent un numéro. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'series_kind_key', columns: ['kind', 'name_key'])]
class Series
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 200)]
    private string $nameKey;

    /** Nombre de tomes parus, si connu : sert à lister les derniers manquants. */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $total = null;

    public function __construct(
        #[ORM\Column(length: 20, enumType: ItemKind::class)]
        private ItemKind $kind,
        #[ORM\Column(length: 200)]
        private string $name,
    ) {
        $this->id = Uuid::v7();
        $this->nameKey = self::key($name);
    }

    public static function key(string $name): string
    {
        $key = Text::key($name);

        // Nom sans aucune lettre latine : on garde l'écriture d'origine.
        return mb_substr('' === $key ? mb_strtolower($name) : $key, 0, 200);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getKind(): ItemKind
    {
        return $this->kind;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getTotal(): ?int
    {
        return $this->total;
    }

    public function update(string $name, ?int $total): void
    {
        $this->name = $name;
        $this->nameKey = self::key($name);
        $this->total = $total;
    }
}
