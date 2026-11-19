<?php

namespace App\Data\Users;

use App\Enums\Role;

final readonly class InviteUserData
{
    public function __construct(
        public string $name,
        public string $username,
        public string $email,
        public Role $role,
    ) {}
}
