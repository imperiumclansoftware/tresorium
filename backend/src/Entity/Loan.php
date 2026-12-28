<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Un prêt. Un objet n'a qu'un prêt en cours à la fois (index unique partiel loan_open_item, en SQL). */
#[ORM\Entity]
class Loan
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $returnedOn = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'loans')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Item $item,
        #[ORM\Column(length: 80)]
        private string $borrower,
        #[ORM\Column(type: 'date_immutable')]
        private \DateTimeImmutable $lentOn,
        #[ORM\Column(type: 'date_immutable', nullable: true)]
        private ?\DateTimeImmutable $dueOn,
    ) {
        $this->id = Uuid::v7();
    }

    public function getItem(): Item
    {
        return $this->item;
    }

    public function isOpen(): bool
    {
        return null === $this->returnedOn;
    }

    public function close(\DateTimeImmutable $day): void
    {
        $this->returnedOn = $day;
    }

    /** @return array{id: string, borrower: string, lentOn: string, dueOn: ?string, returnedOn: ?string, late: bool} */
    public function toArray(): array
    {
        return [
            'id' => (string) $this->id,
            'borrower' => $this->borrower,
            'lentOn' => $this->lentOn->format('Y-m-d'),
            'dueOn' => $this->dueOn?->format('Y-m-d'),
            'returnedOn' => $this->returnedOn?->format('Y-m-d'),
            'late' => $this->isOpen() && null !== $this->dueOn && $this->dueOn < new \DateTimeImmutable('today'),
        ];
    }
}
