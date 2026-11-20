<?php

namespace App\Services\Tickets;

use App\Domain\Ticket\TicketStatus;
use App\Exceptions\Http\ProblemException;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Administration des équipes (files de traitement).
 *
 * Invariants : nom unique (index en base) ; un utilisateur appartient à une seule équipe ;
 * une équipe qui a encore des tickets ouverts ne se désactive pas (ils resteraient orphelins
 * dans une file que plus personne ne voit).
 */
class TeamManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name?: string, supervisor_id?: int|null}  $attributes
     */
    public function create(User $actor, array $attributes): Team
    {
        return $this->guardUniqueness(fn () => DB::transaction(function () use ($actor, $attributes): Team {
            $team = Team::query()->create($attributes);
            $this->audit->record('team.created', target: $team, actor: $actor, metadata: ['name' => $team->name]);

            return $team;
        }));
    }

    /**
     * @param  array{name?: string, supervisor_id?: int|null, is_active?: bool}  $changes
     */
    public function update(User $actor, Team $team, array $changes): Team
    {
        return $this->guardUniqueness(fn () => DB::transaction(function () use ($actor, $team, $changes): Team {
            /** @var Team $locked */
            $locked = Team::query()->whereKey($team->getKey())->lockForUpdate()->firstOrFail();

            if (($changes['is_active'] ?? true) === false && $locked->is_active) {
                $open = Ticket::query()
                    ->where('team_id', $locked->id)
                    ->whereIn('status', array_map(fn (TicketStatus $s) => $s->value, TicketStatus::open()))
                    ->count();

                if ($open > 0) {
                    throw new ProblemException(
                        409,
                        'team-has-open-tickets',
                        'Équipe avec des tickets ouverts.',
                        "Cette équipe a encore {$open} ticket(s) ouvert(s) : réorientez-les avant de la désactiver.",
                        ['open_tickets' => $open],
                    );
                }
            }

            $before = [];
            $after = [];

            foreach ($changes as $field => $value) {
                $locked->setAttribute($field, $value);

                if ($locked->isDirty($field)) {
                    $before[$field] = $locked->getOriginal($field);
                    $after[$field] = $locked->getAttribute($field);
                }
            }

            if ($after !== []) {
                $locked->save();
                $this->audit->record('team.updated', target: $locked, changes: ['before' => $before, 'after' => $after], actor: $actor);
            }

            return $locked;
        }));
    }

    /**
     * @param  list<string>  $userUlids  liste complète des membres
     */
    public function syncMembers(User $actor, Team $team, array $userUlids): Team
    {
        return DB::transaction(function () use ($actor, $team, $userUlids): Team {
            /** @var Team $locked */
            $locked = Team::query()->whereKey($team->getKey())->lockForUpdate()->firstOrFail();

            $current = User::query()->where('team_id', $locked->id)->pluck('ulid')->all();
            $added = array_values(array_diff($userUlids, $current));
            $removed = array_values(array_diff($current, $userUlids));

            if ($removed !== []) {
                User::query()->whereIn('ulid', $removed)->update(['team_id' => null]);
            }
            if ($added !== []) {
                User::query()->whereIn('ulid', $added)->update(['team_id' => $locked->id]);
            }

            if ($added !== [] || $removed !== []) {
                $this->audit->record('team.members-updated', target: $locked, actor: $actor, metadata: [
                    'added' => $added,
                    'removed' => $removed,
                ]);
            }

            return $locked;
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function guardUniqueness(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Une équipe porte déjà ce nom.']);
        }
    }
}
