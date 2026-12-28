<?php

declare(strict_types=1);

namespace App\Dto\Details;

use Symfony\Component\Validator\Constraints as Assert;

/** Disques. */
final readonly class MusicDetails
{
    public function __construct(
        #[Assert\Choice(choices: ['', 'CD', 'Vinyle 33 tours', 'Vinyle 45 tours', 'Cassette', 'SACD'])]
        public string $support = '',
        #[Assert\Length(max: 120)]
        public string $genre = '',
        #[Assert\Range(min: 1, max: 200)]
        public ?int $discs = null,
        #[Assert\Range(min: 1, max: 2000)]
        public ?int $tracks = null,
    ) {
    }
}
