<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CoverInput;
use App\Dto\LookupQuery;
use App\Dto\SourceKeyInput;
use App\Entity\User;
use App\Lookup\CoverFetcher;
use App\Lookup\LookupService;
use App\Lookup\SourceKeys;
use App\Photo\PhotoException;
use App\Photo\PhotoStorage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class LookupController extends AbstractController
{
    #[Route('/api/lookup', name: 'lookup', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function find(#[MapQueryString] LookupQuery $query, #[CurrentUser] User $user, LookupService $lookup, #[Target('lookup.limiter')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        if (!$limiter->create((string) $user->getId())->consume()->isAccepted()) {
            return $this->json(['error' => 'Trop de recherches d’affilée : patientez une minute.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        return $this->json($lookup->find(trim($query->q), $query->kind));
    }

    #[Route('/api/lookup/covers', name: 'lookup_covers', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function covers(#[MapQueryString] LookupQuery $query, #[CurrentUser] User $user, LookupService $lookup, #[Target('lookup.limiter')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        if (null === $query->kind) {
            return $this->json(['error' => 'Famille manquante.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!$limiter->create((string) $user->getId())->consume()->isAccepted()) {
            return $this->json(['error' => 'Trop de recherches d’affilée : patientez une minute.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        return $this->json($lookup->covers(trim($query->q), $query->kind));
    }

    /** Aperçu d'une couverture proposée : l'image passe par nous, le navigateur ne contacte aucun site tiers. */
    #[Route('/api/lookup/cover', name: 'lookup_cover', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function cover(#[MapQueryString] CoverInput $input, CoverFetcher $fetcher, PhotoStorage $storage): Response
    {
        $bytes = $fetcher->fetch($input->url);
        try {
            $image = null === $bytes ? null : ($storage->convert($bytes)['thumb'] ?? null);
        } catch (PhotoException) {
            $image = null;
        }

        return null === $image
            ? new Response(status: Response::HTTP_NOT_FOUND)
            : new Response($image, headers: ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** Dit seulement quelles clés sont renseignées, jamais leur valeur. */
    #[Route('/api/admin/sources', name: 'admin_sources', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function sources(SourceKeys $keys): JsonResponse
    {
        return $this->json(array_combine(SourceKeys::NAMES, array_map($keys->has(...), SourceKeys::NAMES)));
    }

    #[Route('/api/admin/sources/{name}', name: 'admin_source_set', requirements: ['name' => 'tmdb_token|rebrickable_key|igdb_client_id|igdb_client_secret'], methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function setSource(string $name, #[MapRequestPayload] SourceKeyInput $input, SourceKeys $keys): Response
    {
        $keys->set($name, trim($input->value));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
