<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Un prêt. */
final readonly class LoanInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 80)]
        public string $borrower,
        #[Assert\NotNull]
        #[Assert\Date]
        public string $lentOn,
        #[Assert\Date]
        public ?string $dueOn = null,
    ) {
    }

    #[Assert\IsTrue(message: 'Le retour prévu doit suivre la date du prêt.')]
    public function isDueAfterLoan(): bool
    {
        return null === $this->dueOn || $this->dueOn >= $this->lentOn;
    }
}
