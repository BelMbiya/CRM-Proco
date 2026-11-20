<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\SavedView;
use App\Models\Ticket;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Vues sauvegardées de la file (US-2.6). Lecture : les miennes + celles partagées à mon équipe.
 * Suppression : uniquement les miennes (une vue d'équipe d'un autre répond 404).
 */
class SavedViewController extends Controller
{
    /**
     * Mes vues et celles partagées à mon équipe.
     *
     * @response array{data: list<array{id: string, name: string, query: string, shared: bool, owned: bool}>}
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Ticket::class);
        $user = $this->user($request);

        $views = SavedView::query()
            ->where(fn (Builder $q) => $q->where('user_id', $user->id)
                ->when($user->team_id !== null, fn (Builder $shared) => $shared->orWhere('team_id', $user->team_id)))
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $views->map(fn (SavedView $view) => $this->present($view, $user))->values()->all()]);
    }

    /**
     * Enregistrer la vue courante (`shared` : à toute mon équipe, superviseurs uniquement).
     *
     * @status 201
     *
     * @response array{data: array{id: string, name: string, query: string, shared: bool, owned: bool}}
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Ticket::class);
        $user = $this->user($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:60', $this->uniqueName($user)],
            'query' => ['present', 'nullable', 'string', 'max:500', $this->knownParameters()],
            'shared' => ['sometimes', 'boolean', $this->canShare($user)],
        ]);

        if (SavedView::query()->where('user_id', $user->id)->count() >= SavedView::MAX_PER_USER) {
            throw ValidationException::withMessages(['name' => 'Trente vues au plus : supprimez-en une avant d\'en créer une autre.']);
        }

        $view = SavedView::query()->create([
            'user_id' => $user->id,
            'team_id' => ($validated['shared'] ?? false) ? $user->team_id : null,
            'name' => trim((string) $validated['name']),
            'query' => (string) ($validated['query'] ?? ''),
        ]);

        return response()->json(['data' => $this->present($view, $user)], 201);
    }

    /**
     * Supprimer une de mes vues.
     */
    public function destroy(Request $request, string $view): Response
    {
        SavedView::query()->where('ulid', strtolower($view))->where('user_id', $this->user($request)->id)->firstOrFail()->delete();

        return response()->noContent();
    }

    /**
     * @return array{id: string, name: string, query: string, shared: bool, owned: bool}
     */
    private function present(SavedView $view, User $user): array
    {
        return [
            'id' => $view->ulid,
            'name' => $view->name,
            'query' => $view->query,
            'shared' => $view->team_id !== null,
            'owned' => $view->user_id === $user->id,
        ];
    }

    private function uniqueName(User $user): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($user): void {
            if (! is_string($value) || trim($value) === '') {
                $fail('Donnez un nom à la vue.');
            } elseif (SavedView::query()->where('user_id', $user->id)->whereRaw('lower(name) = lower(?)', [trim($value)])->exists()) {
                $fail('Vous avez déjà une vue de ce nom.');
            }
        };
    }

    /** Liste blanche des paramètres de la file : une vue ne transporte que des filtres. */
    private function knownParameters(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            parse_str((string) $value, $parameters);

            if (array_diff(array_keys($parameters), SavedView::PARAMETERS) !== [] || array_filter($parameters, fn ($v) => ! is_string($v)) !== []) {
                $fail('Cette vue contient des paramètres inconnus.');
            }
        };
    }

    private function canShare(User $user): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($user): void {
            if ($value && (! $user->hasPermissionTo(Permission::TicketsAssign->value) || $user->team_id === null)) {
                $fail('Seul un superviseur rattaché à une équipe peut partager une vue.');
            }
        };
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
