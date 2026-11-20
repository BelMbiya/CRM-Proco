<?php

namespace App\Http\Resources\Authorization;

use App\Enums\Role as RoleEnum;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $definition = $this->definition();

        return [
            'name' => $this->name,
            'label' => $definition?->label() ?? $this->name,
            'rank' => $definition?->rank() ?? 0,
            'requires_two_factor' => $definition?->requiresTwoFactor() ?? false,
            'editable' => $definition !== RoleEnum::SuperAdmin,
            'users_count' => $this->whenHas('users_count', fn () => (int) $this->users_count),
            'permissions' => $this->permissionNames(),
        ];
    }
}
