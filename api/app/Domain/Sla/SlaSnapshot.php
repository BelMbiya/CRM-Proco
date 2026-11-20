<?php

namespace App\Domain\Sla;

use App\Domain\Ticket\TicketStatus;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * État SLA d'un ticket à un instant donné (calcul pur, aucune requête) :
 *
 *  - met / missed : l'objectif est atteint, à temps ou en retard ;
 *  - paused : horloge suspendue (« attente client ») ;
 *  - breached : échéance dépassée, objectif non atteint ;
 *  - warning : 80 % du délai consommé ;
 *  - ok : dans les temps ;
 *  - stopped : ticket annulé, plus de suivi.
 */
final class SlaSnapshot
{
    /**
     * @return array{first_response: array{due_at: string, state: string}, resolution: array{due_at: string, state: string}, paused: bool}|null
     */
    public static function for(Ticket $ticket, CarbonImmutable $now): ?array
    {
        if ($ticket->first_response_due_at === null || $ticket->resolution_due_at === null) {
            return null; // ticket antérieur à la mise en place des SLA
        }

        $paused = $ticket->sla_paused_at !== null;
        $cancelled = $ticket->status === TicketStatus::Cancelled;
        $resolvedAt = in_array($ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true) ? $ticket->resolved_at : null;

        return [
            'first_response' => [
                'due_at' => $ticket->first_response_due_at->toIso8601String(),
                'state' => self::state($ticket->first_response_at, $ticket->first_response_due_at, $ticket->first_response_warn_at, $now, $paused, $cancelled),
            ],
            'resolution' => [
                'due_at' => $ticket->resolution_due_at->toIso8601String(),
                'state' => self::state($resolvedAt, $ticket->resolution_due_at, $ticket->resolution_warn_at, $now, $paused, $cancelled),
            ],
            'paused' => $paused,
        ];
    }

    public static function state(
        ?DateTimeInterface $metAt,
        DateTimeInterface $due,
        ?DateTimeInterface $warn,
        CarbonImmutable $now,
        bool $paused,
        bool $cancelled,
    ): string {
        return match (true) {
            $metAt !== null => $metAt <= $due ? 'met' : 'missed',
            $cancelled => 'stopped',
            $paused => 'paused',
            $now >= $due => 'breached',
            $warn !== null && $now >= $warn => 'warning',
            default => 'ok',
        };
    }
}
