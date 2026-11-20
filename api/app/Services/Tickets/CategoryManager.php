<?php

namespace App\Services\Tickets;

use App\Exceptions\Http\ProblemException;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Administration de l'arbre des catégories (Composite à deux niveaux).
 *
 * Invariants : deux niveaux au plus ; nom unique parmi les sœurs (index unique en base, la
 * validation n'est qu'un confort) ; une catégorie utilisée n'est jamais supprimée — l'historique
 * des plaintes reste lisible — elle se désactive.
 */
class CategoryManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function create(User $actor, string $name, ?TicketCategory $parent): TicketCategory
    {
        return $this->guardUniqueness(fn () => DB::transaction(function () use ($actor, $name, $parent): TicketCategory {
            // Verrou consultatif par niveau : deux créations simultanées ne prennent pas la même position.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ticket-categories:'.($parent->id ?? 'root')]);

            $position = (int) TicketCategory::query()
                ->when($parent, fn ($q) => $q->where('parent_id', $parent?->id), fn ($q) => $q->whereNull('parent_id'))
                ->max('position');
            $hasSiblings = TicketCategory::query()
                ->when($parent, fn ($q) => $q->where('parent_id', $parent?->id), fn ($q) => $q->whereNull('parent_id'))
                ->exists();

            $category = TicketCategory::query()->create([
                'name' => $name,
                'parent_id' => $parent?->id,
                'position' => $hasSiblings ? $position + 1 : 0,
            ]);

            $this->audit->record('ticket-category.created', target: $category, actor: $actor, metadata: ['name' => $name]);

            return $category;
        }));
    }

    /**
     * @param  array{name?: string, is_active?: bool}  $changes
     */
    public function update(User $actor, TicketCategory $category, array $changes): TicketCategory
    {
        return $this->guardUniqueness(fn () => DB::transaction(function () use ($actor, $category, $changes): TicketCategory {
            /** @var TicketCategory $locked */
            $locked = TicketCategory::query()->whereKey($category->getKey())->lockForUpdate()->firstOrFail();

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
                $this->audit->record('ticket-category.updated', target: $locked, changes: ['before' => $before, 'after' => $after], actor: $actor);
            }

            return $locked;
        }));
    }

    /**
     * @param  list<string>  $orderedUlids  toutes les sœurs, dans le nouvel ordre
     */
    public function reorder(User $actor, ?int $parentId, array $orderedUlids): void
    {
        DB::transaction(function () use ($actor, $parentId, $orderedUlids): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ticket-categories:'.($parentId ?? 'root')]);

            // Une seule instruction : chaque ligne reçoit sa position selon son rang dans la liste.
            DB::update(
                'UPDATE ticket_categories AS c SET position = o.position, updated_at = now()
                 FROM unnest(?::char(26)[]) WITH ORDINALITY AS o(ulid, position)
                 WHERE c.ulid = o.ulid',
                ['{'.implode(',', $orderedUlids).'}'],
            );

            $this->audit->record('ticket-category.reordered', actor: $actor, metadata: ['order' => $orderedUlids]);
        });
    }

    public function delete(User $actor, TicketCategory $category): void
    {
        DB::transaction(function () use ($actor, $category): void {
            /** @var TicketCategory $locked */
            $locked = TicketCategory::query()->whereKey($category->getKey())->lockForUpdate()->firstOrFail();

            $used = Ticket::query()->where('category_id', $locked->id)->exists()
                || TicketCategory::query()->where('parent_id', $locked->id)->exists();

            if ($used) {
                throw new ProblemException(
                    409,
                    'category-in-use',
                    'Catégorie utilisée.',
                    'Cette catégorie est utilisée par des tickets ou contient des sous-catégories : désactivez-la plutôt.',
                );
            }

            $this->audit->record('ticket-category.deleted', target: $locked, actor: $actor, metadata: ['name' => $locked->name]);
            $locked->delete();
        });
    }

    /**
     * Course perdue contre une création concurrente du même nom : réponse 422, pas 500.
     *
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
            throw ValidationException::withMessages(['name' => 'Une catégorie porte déjà ce nom à ce niveau.']);
        }
    }
}
