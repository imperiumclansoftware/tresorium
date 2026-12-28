<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PasswordInput
{
    public function __construct(
        #[\SensitiveParameter]
        #[UserPassword(message: 'Mot de passe actuel incorrect.')]
        public string $current,
        #[\SensitiveParameter]
        #[Assert\Length(min: 12, max: 200, minMessage: 'Au moins {{ limit }} caractères.')]
        #[Assert\PasswordStrength(message: 'Mot de passe trop prévisible.')]
        #[Assert\NotCompromisedPassword(message: 'Ce mot de passe figure dans une fuite de données connue.', skipOnError: true)]
        public string $new,
    ) {
    }
}
