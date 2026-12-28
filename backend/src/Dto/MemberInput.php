<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Role;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class MemberInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public string $email,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(min: 2, max: 40)]
        public string $displayName,
        public Role $role = Role::Reader,
    ) {
    }
}
