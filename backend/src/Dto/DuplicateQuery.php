<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ItemKind;
use Symfony\Component\Validator\Constraints as Assert;

/** Recherche d’un objet déjà possédé ou souhaité avant un ajout. */
final readonly class DuplicateQuery
{
    public function __construct(
        #[Assert\Length(max: 30)]
        public string $barcode = '',
        public ?ItemKind $kind = null,
        #[Assert\Length(max: 300)]
        public string $title = '',
        #[Assert\Range(min: 0, max: 5000)]
        public ?int $volume = null,
        #[Assert\Length(max: 60)]
        public string $reference = '',
    ) {
    }
}
