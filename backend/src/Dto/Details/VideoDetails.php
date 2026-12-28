<?php

declare(strict_types=1);

namespace App\Dto\Details;

use Symfony\Component\Validator\Constraints as Assert;

/** DVD, Blu-ray, 4K. */
final readonly class VideoDetails
{
    public function __construct(
        #[Assert\Choice(choices: ['', 'DVD', 'Blu-ray', 'Blu-ray 4K', 'VHS'])]
        public string $support = '',
        #[Assert\Length(max: 120)]
        public string $edition = '',
        #[Assert\Length(max: 60)]
        public string $season = '',
        #[Assert\Range(min: 1, max: 6000)]
        public ?int $runtime = null,
        #[Assert\Length(max: 500)]
        public string $cast = '',
        public bool $boxSet = false,
    ) {
    }
}
