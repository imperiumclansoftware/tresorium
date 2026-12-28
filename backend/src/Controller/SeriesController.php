<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ItemInput;
use App\Dto\SeriesInput;
use App\Entity\Series;
use App\Enum\ItemStatus;
use App\Item\ItemSaver;
use App\Item\SeriesReader;
use App\Repository\ItemRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/series')]
final class SeriesController extends AbstractController
{
    /** Au-delà, une faute de frappe sur le nombre de tomes remplirait la liste de souhaits. */
    private const int MAX_WISHES = 100;

    public function __construct(private readonly EntityManagerInterface $em, private readonly SeriesReader $reader)
    {
    }

    #[Route('', name: 'series_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(['items' => $this->reader->all()]);
    }

    #[Route('/{id}', name: 'series_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted('ROLE_MANAGER')]
    public function update(Series $series, #[MapRequestPayload] SeriesInput $input, ItemRepository $items): JsonResponse
    {
        $renamed = $series->getName() !== trim($input->name);
        $series->update(trim($input->name), $input->total);
        if ($renamed) {
            foreach ($items->findBy(['series' => $series]) as $item) {
                $item->reindex();
            }
        }
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Une série de cette famille porte déjà ce nom.'], Response::HTTP_CONFLICT);
        }

        return $this->json($this->reader->one($series));
    }

    /** Ajoute les tomes manquants à la liste de souhaits. */
    #[Route('/{id}/wish-missing', name: 'series_wish', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function wishMissing(Series $series, ItemSaver $saver): JsonResponse
    {
        $missing = $this->reader->one($series)['missing'];
        if (\count($missing) > self::MAX_WISHES) {
            return $this->json(['error' => \sprintf('%d tomes manquants : vérifiez le nombre de tomes parus.', \count($missing))], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->em->wrapInTransaction(static function () use ($series, $missing, $saver): void {
            foreach ($missing as $volume) {
                $saver->save(null, new ItemInput(kind: $series->getKind(), title: $series->getName(), status: ItemStatus::Wished, seriesName: $series->getName(), volume: $volume));
            }
        });

        return $this->json($this->reader->one($series), Response::HTTP_CREATED);
    }
}
