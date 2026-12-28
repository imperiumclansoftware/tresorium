<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Réglages d’une série. */
final readonly class SeriesInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 200)]
        public string $name,
        #[Assert\Range(min: 1, max: 2000)]
        public ?int $total = null,
    ) {
    }
}
