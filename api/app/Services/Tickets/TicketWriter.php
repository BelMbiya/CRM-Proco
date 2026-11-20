<?php

namespace App\Services\Tickets;

use App\Domain\Ticket\TicketStatus;
use App\Domain\Ticket\TicketTransition;
use App\Exceptions\Http\ProblemException;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Point d'écriture unique des tickets (Template Method sur la séquence de concurrence) :
 *
 *   transaction → SELECT … FOR UPDATE → contrôle de `version` (412) → mutation → version + 1.
 *
 * Deux agents qui agissent au même instant sont sérialisés par le verrou de ligne ; le second
 * voit la version déjà incrémentée et reçoit 412 au lieu d'écraser l'action du premier.
 * Le verrou ne porte que sur CE ticket : le reste de la file n'est jamais bloqué.
 */
class TicketWriter
{
    /**
     * @param  callable(Ticket): void  $mutation  reçoit le ticket verrouillé et relu
     * @param  (callable(Ticket): void)|null  $precondition  contrôles métier avant la version (ex. déjà pris → 409)
     */
    public function mutate(Ticket $ticket, int $expectedVersion, callable $mutation, ?callable $precondition = null): Ticket
    {
        return DB::transaction(function () use ($ticket, $expectedVersion, $mutation, $precondition): Ticket {
            /** @var Ticket $locked */
            $locked = Ticket::query()->whereKey($ticket->getKey())->lockForUpdate()->firstOrFail();

            if ($precondition !== null) {
                $precondition($locked);
            }

            if ($locked->version !== $expectedVersion) {
                throw ProblemException::ticketModified($locked->version);
            }

            $mutation($locked);

            $locked->version = $locked->version + 1;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Change le statut d'un ticket verrouillé et trace le changement avec la durée passée
     * dans l'état précédent (base des temps de traitement et des SLA).
     */
    public function changeStatus(Ticket $locked, TicketStatus $to, User $actor, ?TicketTransition $transition = null, ?string $reason = null): void
    {
        $now = now();

        TicketStatusHistory::query()->create([
            'ticket_id' => $locked->id,
            'from_status' => $locked->status,
            'to_status' => $to,
            'transition' => $transition,
            'actor_id' => $actor->id,
            'reason' => $reason,
            'duration_seconds' => max(0, (int) $locked->status_changed_at->diffInSeconds($now, true)),
            'created_at' => $now,
        ]);

        $locked->status = $to;
        $locked->status_changed_at = $now;
    }
}
