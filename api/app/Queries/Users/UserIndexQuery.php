<?php

namespace App\Queries\Users;

use App\Enums\Role;
use App\Exceptions\Http\ProblemException;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder : construit la requête de la liste d'administration à partir de paramètres
 * en liste blanche (OWASP A05 / API3). Tout filtre ou tri inconnu → 400.
 *
 * Performance (PostgreSQL) :
 *  - recherche : expression identique à l'index GIN `users_search_trgm` → index utilisé ;
 *  - tris : colonnes indexées + `id` en départage (pagination stable) ;
 *  - rôles chargés en une requête (eager loading), quel que soit le nombre de lignes.
 */
final class UserIndexQuery
{
    public const SEARCH_EXPRESSION = "(name || ' ' || email || ' ' || username)";

    private const FILTERS = ['search', 'role', 'status'];

    private const SORTS = ['name', 'username', 'email', 'created_at', 'last_login_at'];

    private const STATUSES = ['active', 'inactive', 'invited'];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        private readonly array $filters = [],
        private readonly ?string $sort = null,
    ) {}

    /**
     * @return Builder<User>
     */
    public function build(): Builder
    {
        $query = User::query()->with(['roles', 'pendingInvitation']);

        foreach ($this->filters as $name => $value) {
            if (! in_array($name, self::FILTERS, true)) {
                throw ProblemException::invalidQueryParameter("Filtre inconnu : {$name}.");
            }

            if (! is_string($value)) {
                throw ProblemException::invalidQueryParameter("Valeur invalide pour le filtre {$name}.");
            }

            match ($name) {
                'search' => $this->search($query, $value),
                'role' => $this->role($query, $value),
                'status' => $this->status($query, $value),
            };
        }

        $this->applySort($query);

        return $query;
    }

    /**
     * @param  Builder<User>  $query
     */
    private function search(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        // Les jokers SQL saisis par l'utilisateur sont du texte, pas des motifs.
        $escaped = addcslashes($term, '\\%_');

        $query->whereRaw(self::SEARCH_EXPRESSION." ILIKE ? ESCAPE '\\'", ['%'.$escaped.'%']);
    }

    /**
     * @param  Builder<User>  $query
     */
    private function role(Builder $query, string $role): void
    {
        if (Role::tryFrom($role) === null) {
            throw ProblemException::invalidQueryParameter("Rôle inconnu : {$role}.");
        }

        $query->role($role);
    }

    /**
     * @param  Builder<User>  $query
     */
    private function status(Builder $query, string $status): void
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw ProblemException::invalidQueryParameter("Statut inconnu : {$status}.");
        }

        match ($status) {
            'active' => $query->where('is_active', true)->whereNotNull('password')->where('must_change_password', false),
            'inactive' => $query->where('is_active', false),
            // Première connexion en attente : invitation non acceptée, ou mot de passe temporaire.
            'invited' => $query->where('is_active', true)
                ->where(fn (Builder $pending) => $pending->whereNull('password')->orWhere('must_change_password', true)),
        };
    }

    /**
     * @param  Builder<User>  $query
     */
    private function applySort(Builder $query): void
    {
        $sort = $this->sort ?? 'name';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, self::SORTS, true)) {
            throw ProblemException::invalidQueryParameter("Tri inconnu : {$sort}.");
        }

        $query->orderBy($column, $direction)->orderBy('id', $direction);
    }
}
