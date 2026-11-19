<?php

namespace App\Data\Users;

use App\Enums\Role;

/**
 * Modification partielle : un champ null n'est pas modifié.
 */
final readonly class UpdateUserData
{
    public function __construct(
        public ?string $name = null,
        public ?string $username = null,
        public ?string $email = null,
        public ?Role $role = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_filter([
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
        ], fn (?string $value) => $value !== null);
    }
}
