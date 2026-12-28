<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Un rangement. */
final readonly class LocationInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 60)]
        public string $room,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 60)]
        public string $name,
    ) {
    }
}
