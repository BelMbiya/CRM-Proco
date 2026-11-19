<?php

namespace App\Http\Controllers\Api\V1\Authorization;

use App\Actions\Authorization\UpdateRolePermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Authorization\UpdateRolePermissionsRequest;
use App\Http\Resources\Authorization\RoleResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RoleController extends Controller
{
    /**
     * Matrice des rôles.
     *
     * Chaque rôle avec ses permissions et son nombre d'utilisateurs (3 requêtes au total).
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Role::class);

        $counts = DB::table((string) config('permission.table_names.model_has_roles'))
            ->where('model_type', (new User)->getMorphClass())
            ->groupBy('role_id')
            ->selectRaw('role_id, count(*) as aggregate')
            ->pluck('aggregate', 'role_id');

        $roles = Role::query()->with('permissions')->orderBy('id')->get()
            ->each(fn (Role $role) => $role->setAttribute('users_count', (int) ($counts[$role->getKey()] ?? 0)))
            ->sortByDesc(fn (Role $role) => $role->definition()?->rank() ?? 0)
            ->values();

        return RoleResource::collection($roles);
    }

    /**
     * Remplacer les permissions d'un rôle (Super Admin uniquement).
     */
    public function updatePermissions(UpdateRolePermissionsRequest $request, Role $role, UpdateRolePermissions $action): RoleResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new RoleResource($action->handle($actor, $role, $request->permissions()));
    }
}
