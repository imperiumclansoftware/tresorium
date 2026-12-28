<?php

declare(strict_types=1);

namespace App\Dto\Details;

use Symfony\Component\Validator\Constraints as Assert;

/** Statuettes et figurines. */
final readonly class StatueDetails
{
    public function __construct(
        #[Assert\Length(max: 120)]
        public string $license = '',
        #[Assert\Length(max: 120)]
        public string $character = '',
        #[Assert\Length(max: 30)]
        public string $scale = '',
        #[Assert\Length(max: 60)]
        public string $material = '',
        #[Assert\Range(min: 1, max: 1000)]
        public ?int $heightCm = null,
        #[Assert\Length(max: 30)]
        public string $editionNumber = '',
        #[Assert\Range(min: 1, max: 1000000)]
        public ?int $editionSize = null,
        public bool $hasBox = false,
        public bool $hasCertificate = false,
    ) {
    }
}
