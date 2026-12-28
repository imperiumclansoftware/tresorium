<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\MemberInput;
use App\Dto\RoleInput;
use App\Entity\User;
use App\Enum\Role;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Gestion des comptes : pas d'inscription libre, un administrateur crée chaque membre. */
#[Route('/api/admin/users')]
#[IsGranted('ROLE_ADMIN')]
final class AdminController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    #[Route('', name: 'admin_user_list', methods: ['GET'])]
    public function list(UserRepository $users): JsonResponse
    {
        return $this->json(['items' => array_map(static fn (User $u): array => [
            'id' => (string) $u->getId(), 'email' => $u->getEmail(), 'displayName' => $u->getDisplayName(), 'role' => Role::fromRoles($u->getRoles())->value,
        ], $users->findBy([], ['displayName' => 'ASC']))]);
    }

    /** Le mot de passe provisoire n'est renvoyé qu'une fois et n'est jamais stocké en clair. */
    #[Route('', name: 'admin_user_create', methods: ['POST'])]
    public function create(#[MapRequestPayload] MemberInput $input): JsonResponse
    {
        $user = new User(mb_strtolower($input->email), trim($input->displayName));
        $user->setRoles($input->role->symfonyRoles());
        $password = $this->assignPassword($user);
        $this->em->persist($user);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Cet e-mail ou ce nom est déjà utilisé.'], Response::HTTP_CONFLICT);
        }

        return $this->secret($password, Response::HTTP_CREATED);
    }

    #[Route('/{id}/password', name: 'admin_user_password', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    public function resetPassword(User $member): JsonResponse
    {
        $password = $this->assignPassword($member);
        $this->em->flush();

        return $this->secret($password, Response::HTTP_OK);
    }

    /** Son propre rôle ne se change pas : il reste toujours au moins un administrateur. */
    #[Route('/{id}/role', name: 'admin_user_role', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    public function role(User $member, #[MapRequestPayload] RoleInput $input, #[CurrentUser] User $admin): Response
    {
        if ($member->getId()->equals($admin->getId())) {
            return $this->json(['error' => 'Vous ne pouvez pas changer votre propre rôle.'], Response::HTTP_CONFLICT);
        }
        $member->setRoles($input->role->symfonyRoles());
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}', name: 'admin_user_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    public function delete(User $member, #[CurrentUser] User $admin): Response
    {
        if ($member->getId()->equals($admin->getId())) {
            return $this->json(['error' => 'Vous ne pouvez pas supprimer votre propre compte.'], Response::HTTP_CONFLICT);
        }
        $this->em->remove($member);
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function assignPassword(User $user): string
    {
        $password = rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '=');
        $user->setPassword($this->hasher->hashPassword($user, $password));

        return $password;
    }

    private function secret(string $password, int $status): JsonResponse
    {
        return $this->json(['temporaryPassword' => $password], $status, ['Cache-Control' => 'no-store']);
    }
}
