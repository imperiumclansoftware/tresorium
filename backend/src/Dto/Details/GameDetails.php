<?php

declare(strict_types=1);

namespace App\Dto\Details;

use Symfony\Component\Validator\Constraints as Assert;

/** Jeux vidéo. */
final readonly class GameDetails
{
    public function __construct(
        #[Assert\Length(max: 60)]
        public string $platform = '',
        #[Assert\Length(max: 120)]
        public string $edition = '',
        #[Assert\Length(max: 120)]
        public string $genre = '',
        public bool $hasBox = false,
        public bool $hasManual = false,
    ) {
    }
}
