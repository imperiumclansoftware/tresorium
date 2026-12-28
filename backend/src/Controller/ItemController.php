<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\DuplicateQuery;
use App\Dto\ItemInput;
use App\Dto\ItemQuery;
use App\Entity\Item;
use App\Item\ItemSaver;
use App\Repository\ItemRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** La collection est commune au foyer : tout membre la lit, les gestionnaires la modifient (ADR 0003). */
#[Route('/api/items')]
final class ItemController extends AbstractController
{
    public function __construct(private readonly ItemRepository $items, private readonly ItemSaver $saver)
    {
    }

    #[Route('', name: 'item_list', methods: ['GET'])]
    public function list(#[MapQueryString] ItemQuery $query = new ItemQuery()): JsonResponse
    {
        $page = $this->items->search($query);

        return $this->json([
            'total' => $page['total'],
            'pageSize' => ItemQuery::PAGE_SIZE,
            'items' => array_map(static fn (Item $i): array => $i->toSummary(), $page['items']),
        ]);
    }

    #[Route('/duplicates', name: 'item_duplicates', methods: ['GET'], priority: 1)]
    public function duplicates(#[MapQueryString] DuplicateQuery $query = new DuplicateQuery()): JsonResponse
    {
        return $this->json(['items' => array_map(static fn (Item $i): array => $i->toSummary(), $this->items->duplicates($query))]);
    }

    #[Route('/{id}', name: 'item_show', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    public function show(Item $item): JsonResponse
    {
        return $this->json($item->toArray());
    }

    #[Route('', name: 'item_create', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function create(#[MapRequestPayload] ItemInput $input): JsonResponse
    {
        return $this->json($this->saver->save(null, $input)->toArray(), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'item_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted('ROLE_MANAGER')]
    public function update(Item $item, #[MapRequestPayload] ItemInput $input): JsonResponse
    {
        return $this->json($this->saver->save($item, $input)->toArray());
    }

    #[Route('/{id}', name: 'item_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    #[IsGranted('ROLE_MANAGER')]
    public function delete(Item $item): Response
    {
        $this->saver->delete($item);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
