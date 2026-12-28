<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\LoanInput;
use App\Entity\Item;
use App\Entity\Loan;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class LoanController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Prêts en cours (les plus urgents d'abord), puis les 50 derniers retours. */
    #[Route('/api/loans', name: 'loan_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $repository = $this->em->getRepository(Loan::class);
        $row = static fn (Loan $loan): array => [...$loan->toArray(), 'item' => $loan->getItem()->toSummary()];
        /** @var list<Loan> $open */
        $open = $repository->createQueryBuilder('l')->addSelect('COALESCE(l.dueOn, :never) AS HIDDEN due')
            ->where('l.returnedOn IS NULL')->setParameter('never', '9999-12-31')->orderBy('due')->addOrderBy('l.lentOn')->getQuery()->getResult();
        /** @var list<Loan> $returned */
        $returned = $repository->createQueryBuilder('l')->where('l.returnedOn IS NOT NULL')
            ->orderBy('l.returnedOn', 'DESC')->addOrderBy('l.id', 'DESC')->setMaxResults(50)->getQuery()->getResult();

        return $this->json(['open' => array_map($row, $open), 'returned' => array_map($row, $returned)]);
    }

    #[Route('/api/items/{id}/loans', name: 'loan_create', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function create(Item $item, #[MapRequestPayload] LoanInput $input): JsonResponse
    {
        if ($item->isWished()) {
            return $this->json(['error' => 'Un objet souhaité ne peut pas être prêté.'], Response::HTTP_CONFLICT);
        }
        $this->em->persist(new Loan($item, trim($input->borrower), new \DateTimeImmutable($input->lentOn), null === $input->dueOn ? null : new \DateTimeImmutable($input->dueOn)));
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Cet objet est déjà prêté.'], Response::HTTP_CONFLICT);
        }
        $this->em->refresh($item);

        return $this->json($item->toArray(), Response::HTTP_CREATED);
    }

    #[Route('/api/loans/{id}/return', name: 'loan_return', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function giveBack(Loan $loan): JsonResponse
    {
        if ($loan->isOpen()) {
            $loan->close(new \DateTimeImmutable('today'));
            $this->em->flush();
        }

        return $this->json($loan->getItem()->toArray());
    }
}
