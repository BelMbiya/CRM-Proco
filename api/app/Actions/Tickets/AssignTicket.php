<?php

namespace App\Actions\Tickets;

use App\Domain\Ticket\Exceptions\InvalidTicketTransition;
use App\Events\TicketChanged;
use App\Exceptions\Http\ProblemException;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tickets\TicketNotifier;
use App\Services\Tickets\TicketWriter;

/**
 * Assigne (ou réoriente) un ticket. Utilisée par le superviseur (assign) et par l'agent qui
 * prend un ticket de sa file (claim, avec la garde « encore libre »).
 *
 * Effets : historique d'assignation ; un ticket « nouveau » devient « assigné » (historique
 * des statuts) ; version + 1 ; audit.
 */
class AssignTicket
{
    public function __construct(
        private readonly TicketWriter $writer,
        private readonly AuditLogger $audit,
        private readonly TicketNotifier $notifier,
    ) {}

    public function handle(User $actor, Ticket $ticket, User $assignee, int $version, ?Team $team = null, ?string $reason = null): Ticket
    {
        return $this->assign($actor, $ticket, $assignee, $version, $team, $reason, onlyIfUnassigned: false);
    }

    public function claim(User $actor, Ticket $ticket, int $version): Ticket
    {
        return $this->assign($actor, $ticket, $actor, $version, null, null, onlyIfUnassigned: true);
    }

    private function assign(User $actor, Ticket $ticket, User $assignee, int $version, ?Team $team, ?string $reason, bool $onlyIfUnassigned): Ticket
    {
        $precondition = function (Ticket $locked) use ($onlyIfUnassigned): void {
            // Course « deux agents prennent le même ticket » : le second voit l'assigné du premier.
            if ($onlyIfUnassigned && $locked->assignee_id !== null) {
                throw ProblemException::ticketAlreadyAssigned();
            }

            if (! $locked->state()->canBeAssigned()) {
                throw InvalidTicketTransition::notAssignable($locked->status);
            }
        };

        $mutation = function (Ticket $locked) use ($actor, $assignee, $team, $reason): void {
            TicketAssignment::query()->create([
                'ticket_id' => $locked->id,
                'from_assignee_id' => $locked->assignee_id,
                'to_assignee_id' => $assignee->id,
                'from_team_id' => $locked->team_id,
                'to_team_id' => $team->id ?? $locked->team_id,
                'actor_id' => $actor->id,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            $next = $locked->state()->statusAfterAssignment();

            if ($next !== $locked->status) {
                $this->writer->changeStatus($locked, $next, $actor);
            }

            $locked->assignee_id = $assignee->id;
            $locked->team_id = $team->id ?? $locked->team_id;
        };

        $updated = $this->writer->mutate($ticket, $version, $mutation, $precondition);

        $this->notifier->assigned($updated, $actor);
        TicketChanged::dispatch($updated, 'assigned', $actor);

        $this->audit->record('ticket.assigned', target: $updated, actor: $actor, metadata: [
            'reference' => $updated->reference,
            'assignee' => $assignee->ulid,
        ]);

        return $updated;
    }
}
