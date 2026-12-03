<?php

namespace App\Actions\Tickets;

use App\Domain\Ticket\TicketPriority;
use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tickets\SlaPolicy;
use App\Services\Tickets\TicketWriter;

/**
 * Reclassifie un ticket (priorité, catégorie, objet) sous verrou + version. Un changement de
 * priorité recalcule les échéances SLA. La modification apparaît dans la chronologie (libellés
 * lisibles) et dans l'audit (valeurs techniques avant/après).
 */
class UpdateTicket
{
    public function __construct(
        private readonly TicketWriter $writer,
        private readonly SlaPolicy $sla,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{priority?: TicketPriority, category_id?: int, subject?: string}  $changes
     */
    public function handle(User $actor, Ticket $ticket, array $changes, int $version): Ticket
    {
        $before = [];
        $after = [];
        $readable = [];

        $updated = $this->writer->mutate($ticket, $version, function (Ticket $locked) use ($actor, $changes, &$before, &$after, &$readable): void {
            foreach ($changes as $field => $value) {
                $previous = $locked->getAttribute($field);
                $locked->setAttribute($field, $value);

                if (! $locked->isDirty($field)) {
                    continue;
                }

                $before[$field] = $previous instanceof TicketPriority ? $previous->value : $previous;
                $after[$field] = $value instanceof TicketPriority ? $value->value : $value;
                $readable[$field === 'category_id' ? 'category' : $field] = [
                    'from' => $this->label($field, $previous),
                    'to' => $this->label($field, $value),
                ];
            }

            if (array_key_exists('priority', $after) && $locked->first_response_due_at !== null) {
                $this->sla->schedule($locked);
            }

            if ($readable !== []) {
                TicketEvent::query()->create([
                    'ticket_id' => $locked->id,
                    'type' => TicketEvent::UPDATED,
                    'actor_id' => $actor->id,
                    'data' => ['changes' => $readable],
                    'created_at' => now(),
                ]);
            }
        });

        if ($after !== []) {
            TicketChanged::dispatch($updated, 'updated', $actor);
            $this->audit->record('ticket.updated', target: $updated, changes: ['before' => $before, 'after' => $after], actor: $actor);
        }

        return $updated;
    }

    private function label(string $field, mixed $value): ?string
    {
        return match ($field) {
            'priority' => $value instanceof TicketPriority ? $value->label() : TicketPriority::tryFrom((string) $value)?->label(),
            'category_id' => TicketCategory::query()->whereKey($value)->value('name'),
            default => is_scalar($value) ? (string) $value : null,
        };
    }
}
