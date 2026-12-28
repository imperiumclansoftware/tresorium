<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\PasswordInput;
use App\Dto\ProfileInput;
use App\Entity\User;
use App\Enum\Role;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AuthController extends AbstractController
{
    /** Le firewall json_login authentifie avant d'arriver ici ; un échec renvoie un 401 générique. */
    #[Route('/api/login', name: 'api_login', methods: ['POST'])]
    public function login(#[CurrentUser] ?User $user): JsonResponse
    {
        if (null === $user) {
            return $this->json(['error' => 'Invalid credentials.'], 401);
        }

        return $this->me($user);
    }

    #[Route('/api/me', name: 'api_me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json([
            'id' => (string) $user->getId(),
            'email' => $user->getEmail(),
            'displayName' => $user->getDisplayName(),
            'role' => Role::fromRoles($user->getRoles())->value,
        ]);
    }

    #[Route('/api/me', name: 'api_me_update', methods: ['PUT'])]
    public function updateProfile(#[CurrentUser] User $user, #[MapRequestPayload] ProfileInput $input, EntityManagerInterface $em): JsonResponse
    {
        $user->updateProfile(trim($input->displayName));
        try {
            $em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Ce nom est déjà pris.'], Response::HTTP_CONFLICT);
        }

        return $this->me($user);
    }

    #[Route('/api/me/password', name: 'api_me_password', methods: ['PUT'])]
    public function updatePassword(#[CurrentUser] User $user, #[MapRequestPayload] PasswordInput $input, UserPasswordHasherInterface $hasher, EntityManagerInterface $em): Response
    {
        // Le changement de mot de passe invalide les autres sessions (comparaison du hash par le ContextListener).
        $user->setPassword($hasher->hashPassword($user, $input->new));
        $em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Intercepté par le firewall.');
    }

    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        return $this->json(['status' => 'ok']);
    }
}
