<?php

declare(strict_types=1);

namespace App\Entity;

use App\Dto\ItemInput;
use App\Enum\Condition;
use App\Enum\ItemKind;
use App\Enum\ItemStatus;
use App\Repository\ItemRepository;
use App\Support\Text;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Un objet de la collection du foyer (possédé ou souhaité). Montants en centimes ; inconnu = null, jamais 0. */
#[ORM\Entity(repositoryClass: ItemRepository::class)]
#[ORM\Index(name: 'item_kind_status', columns: ['kind', 'status'])]
#[ORM\Index(name: 'item_barcode', columns: ['barcode'])]
class Item
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 10, enumType: ItemStatus::class)]
    private ItemStatus $status = ItemStatus::Owned;

    #[ORM\Column(length: 300)]
    private string $title = '';

    /** Titre normalisé, pour le tri et les doublons. */
    #[ORM\Column(length: 300)]
    private string $titleKey = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Series $series = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $volume = null;

    #[ORM\Column(length: 300)]
    private string $creators = '';

    #[ORM\Column(length: 150)]
    private string $publisher = '';

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $year = null;

    #[ORM\Column(length: 13, nullable: true)]
    private ?string $barcode = null;

    /** Numéro de set LEGO, référence du catalogue… */
    #[ORM\Column(length: 60)]
    private string $reference = '';

    #[ORM\Column(type: 'text')]
    private string $description = '';

    #[ORM\Column(length: 20, nullable: true, enumType: Condition::class)]
    private ?Condition $condition = null;

    #[ORM\Column(type: 'smallint')]
    private int $quantity = 1;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Location $location = null;

    #[ORM\Column(nullable: true)]
    private ?int $priceCents = null;

    #[ORM\Column(nullable: true)]
    private ?int $valueCents = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $purchasedOn = null;

    #[ORM\Column(type: 'text')]
    private string $notes = '';

    /** @var array<string, mixed> champs propres à la famille, validés par ItemKind::detailsClass() */
    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $details = [];

    /** Texte normalisé interrogé par la recherche (index trigramme). */
    #[ORM\Column(type: 'text')]
    private string $searchText = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, Photo> */
    #[ORM\OneToMany(targetEntity: Photo::class, mappedBy: 'item')]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $photos;

    /** @var Collection<int, Loan> */
    #[ORM\OneToMany(targetEntity: Loan::class, mappedBy: 'item')]
    #[ORM\OrderBy(['lentOn' => 'DESC', 'id' => 'DESC'])]
    private Collection $loans;

    public function __construct(
        #[ORM\Column(length: 20, enumType: ItemKind::class)]
        private ItemKind $kind,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
        $this->photos = new ArrayCollection();
        $this->loans = new ArrayCollection();
    }

    /** @param array<string, mixed> $details déjà validés */
    public function apply(ItemInput $input, array $details, ?Series $series, ?Location $location): void
    {
        $this->status = $input->status;
        $this->title = trim($input->title);
        $this->series = $series;
        $this->volume = $input->volume;
        $this->creators = trim($input->creators);
        $this->publisher = trim($input->publisher);
        $this->year = $input->year;
        $this->barcode = $input->normalizedBarcode();
        $this->reference = trim($input->reference);
        $this->description = trim($input->description);
        $this->condition = $input->condition;
        $this->quantity = $input->quantity;
        $this->location = $location;
        $this->priceCents = self::cents($input->price);
        $this->valueCents = self::cents($input->value);
        $this->purchasedOn = null === $input->purchasedOn ? null : new \DateTimeImmutable($input->purchasedOn);
        $this->notes = trim($input->notes);
        $this->details = $details;
        $this->updatedAt = new \DateTimeImmutable();
        $this->reindex();
    }

    /** À rappeler si le nom de la série change. */
    public function reindex(): void
    {
        $words = array_filter($this->details, \is_string(...));
        $this->titleKey = mb_substr(Text::key($this->title), 0, 300);
        $this->searchText = Text::key(implode(' ', [$this->title, $this->series?->getName(), $this->volume, $this->creators, $this->publisher, $this->year, $this->barcode, $this->reference, ...array_values($words)]));
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getKind(): ItemKind
    {
        return $this->kind;
    }

    public function getSeries(): ?Series
    {
        return $this->series;
    }

    /** @return Collection<int, Photo> */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    public function isWished(): bool
    {
        return ItemStatus::Wished === $this->status;
    }

    public function openLoan(): ?Loan
    {
        return $this->loans->findFirst(static fn (int $i, Loan $loan): bool => $loan->isOpen());
    }

    /** @return array<string, mixed> ce qu'il faut pour une vignette */
    public function toSummary(): array
    {
        $cover = $this->photos->first();

        return [
            'id' => (string) $this->id,
            'kind' => $this->kind->value,
            'status' => $this->status->value,
            'title' => $this->title,
            'seriesId' => null === $this->series ? null : (string) $this->series->getId(),
            'seriesName' => $this->series?->getName(),
            'volume' => $this->volume,
            'creators' => $this->creators,
            'year' => $this->year,
            'reference' => $this->reference,
            'quantity' => $this->quantity,
            'build' => $this->details['build'] ?? null,
            'coverId' => false === $cover ? null : (string) $cover->getId(),
            'loan' => $this->openLoan()?->toArray(),
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            ...$this->toSummary(),
            'publisher' => $this->publisher,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'condition' => $this->condition?->value,
            'location' => $this->location?->toArray(),
            'price' => null === $this->priceCents ? null : $this->priceCents / 100,
            'value' => null === $this->valueCents ? null : $this->valueCents / 100,
            'purchasedOn' => $this->purchasedOn?->format('Y-m-d'),
            'notes' => $this->notes,
            'details' => $this->details,
            'photos' => array_map(static fn (Photo $p): string => (string) $p->getId(), array_values($this->photos->toArray())),
            'loans' => array_map(static fn (Loan $l): array => $l->toArray(), array_values($this->loans->toArray())),
            'createdAt' => $this->createdAt->format(\DATE_ATOM),
            'updatedAt' => $this->updatedAt->format(\DATE_ATOM),
        ];
    }

    private static function cents(?float $amount): ?int
    {
        return null === $amount ? null : (int) round($amount * 100);
    }
}
