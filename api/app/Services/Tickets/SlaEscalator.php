<?php

namespace App\Services\Tickets;

use App\Models\Ticket;
use App\Models\TicketEvent;
use Illuminate\Support\Facades\DB;

/**
 * Escalade SLA (US-2.2), appelée chaque minute par le planificateur.
 *
 * Idempotence et concurrence : chaque alerte est « réclamée » par un UPDATE conditionnel
 * (`… WHERE marqueur IS NULL … RETURNING id`) sur des lignes verrouillées en SKIP LOCKED.
 * Deux exécutions simultanées (deux serveurs, un retard du planificateur) ne réclament jamais
 * la même ligne : chaque alerte part une fois et une seule.
 * Les dépassements sont traités AVANT les approches et posent aussi le marqueur d'approche :
 * après une panne, on n'envoie pas une alerte « 80 % » pour un délai déjà dépassé.
 */
class SlaEscalator
{
    private const BATCH = 500;

    private const OPEN = ['new', 'assigned', 'in_progress', 'waiting_customer', 'waiting_third_party'];

    public function __construct(private readonly TicketNotifier $notifier) {}

    /**
     * @return array{warnings: int, breaches: int}
     */
    public function run(): array
    {
        $counts = ['warnings' => 0, 'breaches' => 0];

        foreach (['first_response', 'resolution'] as $metric) {
            $counts['breaches'] += $this->claim($metric, 'breach');
            $counts['warnings'] += $this->claim($metric, 'warning');
        }

        return $counts;
    }

    private function claim(string $metric, string $kind): int
    {
        $total = 0;

        do {
            // Réservation, trace et notifications dans UNE transaction : un arrêt entre les étapes
            // annule tout (aucune alerte marquée « envoyée » sans l'être). Les notifications,
            // mises en file après commit, ne partent que si la réservation est validée.
            $ids = DB::transaction(function () use ($metric, $kind): array {
                $ids = $this->claimBatch($metric, $kind);

                foreach (Ticket::query()->whereKey($ids)->get() as $ticket) {
                    TicketEvent::query()->create([
                        'ticket_id' => $ticket->id,
                        'type' => $kind === 'breach' ? TicketEvent::SLA_BREACH : TicketEvent::SLA_WARNING,
                        'actor_id' => null,
                        'data' => ['metric' => $metric],
                        'created_at' => now(),
                    ]);
                    $this->notifier->slaAlert($ticket, $kind, $metric);
                }

                return $ids;
            });

            $total += count($ids);
        } while (count($ids) === self::BATCH);

        return $total;
    }

    /**
     * @return list<int>
     */
    private function claimBatch(string $metric, string $kind): array
    {
        $threshold = $kind === 'breach' ? "{$metric}_due_at" : "{$metric}_warn_at";
        $marker = $kind === 'breach' ? "{$metric}_breached_at" : "{$metric}_warned_at";
        // Horloge de l'APPLICATION (et non now() de la base) : une seule référence de temps
        // pour le calcul des échéances et leur constat, testable et cohérente entre serveurs.
        $now = now();
        $set = $kind === 'breach'
            ? "{$marker} = :now, {$metric}_warned_at = COALESCE({$metric}_warned_at, :now)"
            : "{$marker} = :now";
        $pending = $metric === 'first_response' ? 'first_response_at IS NULL' : 'resolved_at IS NULL';
        $open = "'".implode("','", self::OPEN)."'";

        $rows = DB::select(
            "UPDATE tickets SET {$set}
             WHERE id IN (
                 SELECT id FROM tickets
                 WHERE {$threshold} <= :now AND {$marker} IS NULL AND {$pending}
                   AND sla_paused_at IS NULL AND status IN ({$open})
                 ORDER BY {$threshold}
                 LIMIT ".self::BATCH.'
                 FOR UPDATE SKIP LOCKED
             )
             RETURNING id',
            ['now' => $now],
        );

        return array_values(array_map(fn (object $row): int => (int) ((array) $row)['id'], $rows));
    }
}
