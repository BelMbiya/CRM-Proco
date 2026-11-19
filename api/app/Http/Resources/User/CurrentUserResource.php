<?php

namespace App\Http\Resources\User;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Profil de l'utilisateur connecté. Les permissions servent à adapter l'interface ;
 * l'API reste seule juge de chaque action.
 *
 * @mixin User
 */
class CurrentUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'username' => $this->username,
            'name' => $this->name,
            'email' => $this->email,
            'roles' => $this->getRoleNames()->values()->all(),
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values()->all(),
            'two_factor' => [
                'enabled' => $this->hasTwoFactorEnabled(),
                'required' => $this->requiresTwoFactor(),
            ],
            'last_login_at' => $this->last_login_at?->toIso8601String(),
        ];
    }
}
