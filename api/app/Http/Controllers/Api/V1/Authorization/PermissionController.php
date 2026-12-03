<?php

namespace App\Http\Controllers\Api\V1\Authorization;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PermissionController extends Controller
{
    /**
     * Catalogue des permissions, groupées par module.
     *
     * Source : l'énumération App\Enums\Permission (aucune requête SQL).
     *
     * @response array{data: list<array{module: string, label: string, permissions: list<array{name: string, label: string}>}>}
     */
    public function __invoke(): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        $groups = collect(Permission::cases())
            ->groupBy(fn (Permission $p) => $p->module())
            ->map(fn ($permissions, string $module) => [
                'module' => $module,
                'label' => Permission::moduleLabel($module),
                'permissions' => $permissions->map(fn (Permission $p) => ['name' => $p->value, 'label' => $p->label()])->values(),
            ])
            ->values();

        return response()->json(['data' => $groups]);
    }
}
