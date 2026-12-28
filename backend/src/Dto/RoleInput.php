<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Role;

final readonly class RoleInput
{
    public function __construct(public Role $role)
    {
    }
}
