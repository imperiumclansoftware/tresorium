<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ItemKind;
use App\Enum\ItemStatus;
use Symfony\Component\Validator\Constraints as Assert;

/** Filtres de la collection. */
final readonly class ItemQuery
{
    public const int PAGE_SIZE = 48;

    public function __construct(
        #[Assert\Length(max: 100)]
        public string $q = '',
        public ?ItemKind $kind = null,
        public ItemStatus $status = ItemStatus::Owned,
        #[Assert\Uuid]
        public ?string $location = null,
        #[Assert\Uuid]
        public ?string $series = null,
        public bool $lent = false,
        /** Objets sans rangement. */
        public bool $noLocation = false,
        /** Films et disques sans support, jeux sans console. */
        public bool $noSupport = false,
        #[Assert\Choice(choices: ['title', 'recent', 'value', 'year'])]
        public string $sort = 'title',
        #[Assert\Range(min: 1, max: 10000)]
        public int $page = 1,
    ) {
    }
}
