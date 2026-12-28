<?php

declare(strict_types=1);

namespace App\Enum;

/** Rôle d'un membre du foyer : lire, gérer la collection, ou gérer aussi les comptes et les sources. */
enum Role: string
{
    case Reader = 'reader';
    case Manager = 'manager';
    case Admin = 'admin';

    /** @return list<string> */
    public function symfonyRoles(): array
    {
        return match ($this) {
            self::Reader => [],
            self::Manager => ['ROLE_MANAGER'],
            self::Admin => ['ROLE_ADMIN'],
        };
    }

    /** @param list<string> $roles */
    public static function fromRoles(array $roles): self
    {
        return match (true) {
            \in_array('ROLE_ADMIN', $roles, true) => self::Admin,
            \in_array('ROLE_MANAGER', $roles, true) => self::Manager,
            default => self::Reader,
        };
    }
}
