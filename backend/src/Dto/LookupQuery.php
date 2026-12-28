<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ItemKind;
use Symfony\Component\Validator\Constraints as Assert;

/** Recherche dans les sources en ligne, par code-barres ou par titre. */
final readonly class LookupQuery
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(min: 2, max: 150)]
        public string $q,
        public ?ItemKind $kind = null,
    ) {
    }
}
