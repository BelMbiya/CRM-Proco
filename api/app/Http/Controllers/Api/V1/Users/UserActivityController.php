<?php

namespace App\Http\Controllers\Api\V1\Users;

use App\Http\Controllers\Controller;
use App\Http\Resources\Audit\AuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class UserActivityController extends Controller
{
    /**
     * Journal des actions d'un utilisateur.
     *
     * Pagination par curseur (`cursor`, `per_page` ≤ 100) : coût constant même sur des millions
     * d'entrées, grâce à l'index (actor_id, id).
     */
    public function __invoke(Request $request, User $user): AnonymousResourceCollection
    {
        Gate::authorize('viewActivity', $user);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'cursor' => ['sometimes', 'string', 'max:512'],
        ]);

        $logs = AuditLog::query()
            ->where('actor_id', $user->getKey())
            ->orderByDesc('id')
            ->cursorPaginate((int) ($validated['per_page'] ?? 25))
            ->withQueryString();

        return AuditLogResource::collection($logs);
    }
}
