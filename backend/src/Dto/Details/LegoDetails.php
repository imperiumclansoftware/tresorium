<?php

declare(strict_types=1);

namespace App\Dto\Details;

use Symfony\Component\Validator\Constraints as Assert;

/** LEGO : le numéro de set est dans Item::$reference. */
final readonly class LegoDetails
{
    public function __construct(
        #[Assert\Length(max: 120)]
        public string $theme = '',
        #[Assert\Range(min: 1, max: 100000)]
        public ?int $pieces = null,
        #[Assert\Range(min: 0, max: 1000)]
        public ?int $minifigs = null,
        #[Assert\Choice(choices: ['', 'Scellé', 'À monter', 'En cours', 'Monté', 'Démonté'])]
        public string $build = '',
        #[Assert\Length(max: 1000)]
        public string $missingPieces = '',
        public bool $hasBox = false,
        public bool $hasManual = false,
    ) {
    }
}
