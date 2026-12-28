<?php

declare(strict_types=1);

namespace App\Setup;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Premier administrateur créé depuis l'interface (installation sans identifiant pré-configuré) :
 * possible seulement tant qu'aucun compte n'existe, dans une transaction sous verrou consultatif PostgreSQL (deux
 * formulaires envoyés en même temps ne créent qu'un compte), avec le code d'installation des journaux du conteneur.
 */
final readonly class FirstAdmin
{
    /** Clé du verrou consultatif (pg_advisory_xact_lock). */
    private const int LOCK_KEY = 74_201_903;

    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
        private SetupCode $code,
    ) {
    }

    public function isPending(): bool
    {
        return 0 === $this->em->getRepository(User::class)->count([]);
    }

    /**
     * @throws SetupException message pour l'interface
     */
    public function create(string $code, string $email, string $displayName, string $password): User
    {
        $user = $this->em->wrapInTransaction(function () use ($code, $email, $displayName, $password): User {
            $this->em->getConnection()->executeStatement('SELECT pg_advisory_xact_lock('.self::LOCK_KEY.')');
            if (!$this->isPending()) {
                throw new SetupException('L’installation est déjà terminée : connectez-vous.');
            }
            if (!$this->code->verify($code)) {
                throw new SetupException('Code d’installation incorrect : relisez-le dans les journaux du conteneur.');
            }
            $user = new User(mb_strtolower(trim($email)), trim($displayName));
            $user->setRoles(['ROLE_ADMIN']);
            $user->setPassword($this->hasher->hashPassword($user, $password));
            $this->em->persist($user);
            $this->em->flush();

            return $user;
        });
        $this->code->clear();

        return $user;
    }
}
