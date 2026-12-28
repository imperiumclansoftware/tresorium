<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Clé d’une source ; vide = la retirer. */
final readonly class SourceKeyInput
{
    public function __construct(
        #[Assert\Length(max: 1000)]
        public string $value,
    ) {
    }
}
