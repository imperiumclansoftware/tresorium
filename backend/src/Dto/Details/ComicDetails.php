<?php

declare(strict_types=1);

namespace App\Dto\Details;

use Symfony\Component\Validator\Constraints as Assert;

/** BD, mangas, comics. */
final readonly class ComicDetails
{
    public function __construct(
        #[Assert\Choice(choices: ['', 'BD', 'Manga', 'Comics', 'Roman graphique', 'Intégrale'])]
        public string $format = '',
        #[Assert\Length(max: 120)]
        public string $edition = '',
        #[Assert\Range(min: 1, max: 10000)]
        public ?int $pages = null,
        #[Assert\Length(max: 120)]
        public string $collection = '',
    ) {
    }
}
