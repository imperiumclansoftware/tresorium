<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Condition;
use App\Enum\ItemKind;
use App\Enum\ItemStatus;
use App\Support\Barcode;
use Symfony\Component\Validator\Constraints as Assert;

/** Un objet saisi ; `details` est validé à part selon la famille (PayloadMapper). */
final readonly class ItemInput
{
    /** @param array<mixed> $details */
    public function __construct(
        public ItemKind $kind,
        #[Assert\NotBlank(normalizer: 'trim', message: 'Le titre est obligatoire.')]
        #[Assert\Length(max: 300)]
        public string $title,
        public ItemStatus $status = ItemStatus::Owned,
        #[Assert\Length(max: 200)]
        public string $seriesName = '',
        #[Assert\Range(min: 0, max: 5000)]
        public ?int $volume = null,
        #[Assert\Length(max: 300)]
        public string $creators = '',
        #[Assert\Length(max: 150)]
        public string $publisher = '',
        #[Assert\Range(min: 1000, max: 2200)]
        public ?int $year = null,
        #[Assert\Length(max: 30)]
        public string $barcode = '',
        #[Assert\Length(max: 60)]
        public string $reference = '',
        #[Assert\Length(max: 5000)]
        public string $description = '',
        public ?Condition $condition = null,
        #[Assert\Range(min: 1, max: 999)]
        public int $quantity = 1,
        #[Assert\Uuid]
        public ?string $locationId = null,
        #[Assert\Range(min: 0, max: 1000000)]
        public ?float $price = null,
        #[Assert\Range(min: 0, max: 1000000)]
        public ?float $value = null,
        #[Assert\Date]
        public ?string $purchasedOn = null,
        #[Assert\Length(max: 5000)]
        public string $notes = '',
        public array $details = [],
    ) {
    }

    #[Assert\IsTrue(message: 'Ce code-barres est invalide : vérifiez les chiffres.')]
    public function isBarcodeValid(): bool
    {
        return '' === trim($this->barcode) || null !== $this->normalizedBarcode();
    }

    public function normalizedBarcode(): ?string
    {
        return Barcode::normalize($this->barcode);
    }
}
