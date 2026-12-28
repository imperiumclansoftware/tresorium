<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\LocationInput;
use App\Entity\Location;
use App\Support\Row;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/locations')]
final class LocationController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'location_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $counts = $this->em->getConnection()->fetchAllKeyValue("SELECT location_id, SUM(quantity) FROM item WHERE location_id IS NOT NULL AND status = 'owned' GROUP BY location_id");

        return $this->json(['items' => array_map(static fn (Location $l): array => [
            ...$l->toArray(), 'count' => Row::int($counts, (string) $l->getId()),
        ], $this->em->getRepository(Location::class)->findBy([], ['room' => 'ASC', 'name' => 'ASC']))]);
    }

    #[Route('', name: 'location_create', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function create(#[MapRequestPayload] LocationInput $input): JsonResponse
    {
        return $this->save(new Location(trim($input->room), trim($input->name)), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'location_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted('ROLE_MANAGER')]
    public function update(Location $location, #[MapRequestPayload] LocationInput $input): JsonResponse
    {
        $location->rename(trim($input->room), trim($input->name));

        return $this->save($location, Response::HTTP_OK);
    }

    /** Les objets rangés là restent dans la collection, sans rangement. */
    #[Route('/{id}', name: 'location_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    #[IsGranted('ROLE_MANAGER')]
    public function delete(Location $location): Response
    {
        $this->em->remove($location);
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function save(Location $location, int $status): JsonResponse
    {
        $this->em->persist($location);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Ce rangement existe déjà dans cette pièce.'], Response::HTTP_CONFLICT);
        }

        return $this->json($location->toArray(), $status);
    }
}
