<?php

namespace App\Actions\Tickets;

use App\Domain\Ticket\TicketStatus;
use App\Domain\Ticket\TicketTransition;
use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tickets\SlaPolicy;
use App\Services\Tickets\TicketNotifier;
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
        private readonly SlaPolicy $sla,
        private readonly TicketNotifier $notifier,
    ) {}

    public function handle(User $actor, Ticket $ticket, TicketTransition $transition, int $version, ?string $reason): Ticket
    {
        $from = $ticket->status;

        $updated = $this->writer->mutate($ticket, $version, function (Ticket $locked) use ($actor, $transition, $reason, &$from): void {
            $from = $locked->status;
            $to = $locked->state()->apply($transition, $locked->resolved_at);

            $this->writer->changeStatus($locked, $to, $actor, $transition, $reason);

            // US-2.1 : seule l'attente du CLIENT suspend les délais (l'attente d'un tiers reste notre responsabilité).
            if ($to === TicketStatus::WaitingCustomer) {
                $this->sla->pause($locked);
            } elseif ($from === TicketStatus::WaitingCustomer) {
                $this->sla->resume($locked);
            }

            match ($transition) {
                TicketTransition::Resolve => $locked->resolved_at = now(),
                TicketTransition::Reopen => $this->reopen($locked),
                TicketTransition::Close, TicketTransition::Cancel => $locked->closed_at = now(),
                default => null,
            };
        });

        if ($transition === TicketTransition::Reopen) {
            $this->notifier->reopened($updated, $actor);
        }

        TicketChanged::dispatch($updated, 'transitioned', $actor);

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
