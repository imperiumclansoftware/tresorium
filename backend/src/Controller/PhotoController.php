<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CoverInput;
use App\Entity\Item;
use App\Entity\Photo;
use App\Lookup\CoverFetcher;
use App\Photo\PhotoException;
use App\Photo\PhotoStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class PhotoController extends AbstractController
{
    private const int MAX_PHOTOS = 12;

    public function __construct(private readonly EntityManagerInterface $em, private readonly PhotoStorage $storage)
    {
    }

    #[Route('/api/photos/{id}/{size}', name: 'photo_show', requirements: ['id' => Requirement::UUID_V7, 'size' => 'full|thumb'], methods: ['GET'])]
    public function show(Photo $photo, string $size): Response
    {
        $path = $this->storage->path($photo->getId(), $size);
        if (!is_file($path)) {
            return $this->json(['error' => 'Image introuvable.'], Response::HTTP_NOT_FOUND);
        }
        $response = new BinaryFileResponse($path, headers: ['Content-Type' => 'image/webp'], public: false);
        // Une photo renouvelée garde son identifiant : cache d'un jour, puis revalidation.
        $response->setPrivate()->setMaxAge(86400);
        $response->headers->set('Symfony-Session-NoAutoCacheControl', '1');

        return $response;
    }

    #[Route('/api/items/{id}/photos', name: 'photo_upload', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function upload(Item $item, Request $request): JsonResponse
    {
        $file = $request->files->get('photo');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->json(['error' => 'Envoi de l’image incomplet (6 Mo au maximum).'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->add($item, $file->getContent(), null);
    }

    #[Route('/api/items/{id}/cover', name: 'photo_cover_download', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function download(Item $item, #[MapRequestPayload] CoverInput $input, CoverFetcher $fetcher): JsonResponse
    {
        $bytes = $fetcher->fetch($input->url);
        if (null === $bytes) {
            return $this->json(['error' => 'La couverture n’a pas pu être téléchargée.'], Response::HTTP_BAD_GATEWAY);
        }

        return $this->add($item, $bytes, $input->url);
    }

    /** Place la photo en couverture. */
    #[Route('/api/photos/{id}/cover', name: 'photo_first', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted('ROLE_MANAGER')]
    public function first(Photo $photo): JsonResponse
    {
        $position = 1;
        foreach ($photo->getItem()->getPhotos() as $other) {
            $other->moveTo($other === $photo ? 0 : $position++);
        }
        $this->em->flush();

        return $this->fresh($photo->getItem());
    }

    #[Route('/api/photos/{id}', name: 'photo_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    #[IsGranted('ROLE_MANAGER')]
    public function delete(Photo $photo): JsonResponse
    {
        $item = $photo->getItem();
        $id = $photo->getId();
        $this->em->remove($photo);
        $this->em->flush();
        $this->storage->delete($id);

        return $this->fresh($item);
    }

    private function add(Item $item, string $bytes, ?string $sourceUrl): JsonResponse
    {
        $last = $item->getPhotos()->last();
        if ($item->getPhotos()->count() >= self::MAX_PHOTOS) {
            return $this->json(['error' => \sprintf('%d photos au maximum par objet.', self::MAX_PHOTOS)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            $images = $this->storage->convert($bytes);
        } catch (PhotoException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $photo = new Photo($item, false === $last ? 0 : $last->getPosition() + 1, $sourceUrl);
        $this->storage->write($photo->getId(), $images);
        $this->em->persist($photo);
        $this->em->flush();

        return $this->fresh($item, Response::HTTP_CREATED);
    }

    private function fresh(Item $item, int $status = Response::HTTP_OK): JsonResponse
    {
        $this->em->refresh($item);

        return $this->json($item->toArray(), $status);
    }
}
