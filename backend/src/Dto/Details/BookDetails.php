<?php

declare(strict_types=1);

namespace App\Dto\Details;

use Symfony\Component\Validator\Constraints as Assert;

/** Livres. */
final readonly class BookDetails
{
    public function __construct(
        #[Assert\Choice(choices: ['', 'Broché', 'Poche', 'Relié', 'Beau livre'])]
        public string $format = '',
        #[Assert\Range(min: 1, max: 20000)]
        public ?int $pages = null,
        #[Assert\Length(max: 60)]
        public string $language = '',
        #[Assert\Length(max: 120)]
        public string $collection = '',
    ) {
    }
}
