<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Clé d'accès d'une source en ligne, chiffrée (Lookup/SourceKeys) ; jamais renvoyée par l'API. */
#[ORM\Entity]
class SourceKey
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 40)]
        private string $name,
        #[ORM\Column(type: 'text')]
        private string $ciphertext,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCiphertext(): string
    {
        return $this->ciphertext;
    }

    public function replace(string $ciphertext): void
    {
        $this->ciphertext = $ciphertext;
    }
}
