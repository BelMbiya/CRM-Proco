<?php

namespace App\Http\Controllers\Api\V1\Audit;

use App\Http\Controllers\Controller;
use App\Http\Resources\Audit\AuditLogResource;
use App\Models\AuditLog;
use App\Queries\Audit\AuditLogQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    /**
     * Consulter le journal d'audit.
     *
     * Filtres : `filter[action]` (exacte ou préfixe `auth.*`), `filter[actor]` (identifiant utilisateur),
     * `filter[target_type]` + `filter[target_id]`, `filter[from]` / `filter[to]` (ISO 8601).
     * Pagination par curseur (`cursor`, `per_page` ≤ 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', AuditLog::class);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'cursor' => ['sometimes', 'string', 'max:512'],
            // Sous-clés déclarées pour la documentation OpenAPI ; valeurs contrôlées par AuditLogQuery (400).
            'filter' => ['sometimes', 'array'],
            'filter.action' => ['sometimes', 'string'],
            'filter.actor' => ['sometimes', 'string'],
            'filter.target_type' => ['sometimes', 'string'],
            'filter.target_id' => ['sometimes', 'string'],
            'filter.from' => ['sometimes', 'string'],
            'filter.to' => ['sometimes', 'string'],
        ]);

        // Filtres BRUTS (et non validated(), qui écarterait silencieusement les clés non déclarées) :
        // AuditLogQuery doit voir toute clé inconnue pour la refuser (400).
        /** @var array<string, mixed> $filters */
        $filters = (array) $request->query('filter', []);

        $entries = (new AuditLogQuery($filters))->build()
            ->cursorPaginate((int) ($validated['per_page'] ?? 25))
            ->withQueryString();

        return AuditLogResource::collection($entries);
    }

    /**
     * Afficher une entrée du journal.
     */
    public function show(AuditLog $auditLog): AuditLogResource
    {
        Gate::authorize('view', $auditLog);

        return new AuditLogResource($auditLog->load('actor:id,ulid,username,name'));
    }
}
