<?php

namespace App\Queries\Audit;

use App\Exceptions\Http\ProblemException;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Builder : requête du journal d'audit à partir de filtres en liste blanche.
 *
 * Index servis (PostgreSQL) :
 *  - action exacte ou préfixe (`auth.*`) → audit_logs_action_pattern_index ;
 *  - acteur → (actor_id, id) ; cible → (target_type, target_id, id) ; période → BRIN created_at.
 * Tri : `id` décroissant (monotone), base de la pagination par curseur.
 */
final class AuditLogQuery
{
    private const FILTERS = ['action', 'actor', 'target_type', 'target_id', 'from', 'to'];

    private const ISO_8601 = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(private readonly array $filters = []) {}

    /**
     * @return Builder<AuditLog>
     */
    public function build(): Builder
    {
        $query = AuditLog::query()->with('actor:id,ulid,username,name');

        foreach ($this->filters as $name => $value) {
            if (! in_array($name, self::FILTERS, true)) {
                throw ProblemException::invalidQueryParameter("Filtre inconnu : {$name}.");
            }

            if (! is_string($value) || $value === '' || mb_strlen($value) > 100) {
                throw ProblemException::invalidQueryParameter("Valeur invalide pour le filtre {$name}.");
            }

            match ($name) {
                'action' => $this->action($query, $value),
                'actor' => $query->whereIn('actor_id', User::query()->select('id')->where('ulid', $value)),
                'target_type' => $this->targetType($query, $value),
                'target_id' => $query->where('target_id', $value),
                'from' => $query->where('created_at', '>=', $this->date($name, $value)),
                'to' => $query->where('created_at', '<=', $this->date($name, $value)),
            };
        }

        return $query->orderByDesc('id');
    }

    /**
     * `auth.login.failed` : action exacte ; `auth.*` : toutes les actions du domaine.
     *
     * @param  Builder<AuditLog>  $query
     */
    private function action(Builder $query, string $action): void
    {
        if (str_ends_with($action, '.*')) {
            $prefix = addcslashes(substr($action, 0, -1), '\\%_');
            $query->whereRaw("action LIKE ? ESCAPE '\\'", [$prefix.'%']);

            return;
        }

        $query->where('action', $action);
    }

    /**
     * Seuls les alias publics du morph map sont acceptés (jamais un nom de classe PHP).
     *
     * @param  Builder<AuditLog>  $query
     */
    private function targetType(Builder $query, string $type): void
    {
        if (Relation::getMorphedModel($type) === null) {
            throw ProblemException::invalidQueryParameter("Type de cible inconnu : {$type}.");
        }

        $query->where('target_type', $type);
    }

    private function date(string $filter, string $value): Carbon
    {
        if (preg_match(self::ISO_8601, $value) !== 1) {
            throw ProblemException::invalidQueryParameter("Date invalide pour {$filter} (format ISO 8601 attendu).");
        }

        try {
            return Carbon::parse($value)->utc();
        } catch (Throwable) {
            throw ProblemException::invalidQueryParameter("Date invalide pour {$filter}.");
        }
    }
}
