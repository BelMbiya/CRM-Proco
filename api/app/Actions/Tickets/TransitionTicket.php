<?php

namespace App\Actions\Tickets;

use App\Domain\Ticket\TicketTransition;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tickets\TicketWriter;

/**
 * Fait évoluer le statut d'un ticket via la machine à états (pattern State) :
 * la transition est validée sur l'état RELU SOUS VERROU, jamais sur une copie périmée.
 */
class TransitionTicket
{
    public function __construct(
        private readonly TicketWriter $writer,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, Ticket $ticket, TicketTransition $transition, int $version, ?string $reason): Ticket
    {
        $from = $ticket->status;

        $updated = $this->writer->mutate($ticket, $version, function (Ticket $locked) use ($actor, $transition, $reason, &$from): void {
            $from = $locked->status;
            $to = $locked->state()->apply($transition, $locked->resolved_at);

            $this->writer->changeStatus($locked, $to, $actor, $transition, $reason);

            match ($transition) {
                TicketTransition::Resolve => $locked->resolved_at = now(),
                TicketTransition::Reopen => $this->reopen($locked),
                TicketTransition::Close, TicketTransition::Cancel => $locked->closed_at = now(),
                default => null,
            };
        });

        $this->audit->record('ticket.transitioned', target: $updated, actor: $actor, metadata: [
            'reference' => $updated->reference,
            'transition' => $transition->value,
            'from' => $from->value,
            'to' => $updated->status->value,
        ]);

        return $updated;
    }

    private function reopen(Ticket $locked): void
    {
        $locked->resolved_at = null;
        $locked->reopened_count = $locked->reopened_count + 1;
    }
}
