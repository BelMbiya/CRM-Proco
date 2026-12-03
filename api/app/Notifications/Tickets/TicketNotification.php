<?php

namespace App\Notifications\Tickets;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Socle des notifications de ticket (Template Method : `kind()` et les canaux varient).
 *
 *  - en file « high » et après commit : jamais d'envoi pour une action annulée, jamais de
 *    latence ajoutée à la requête de l'agent (fanout hors requête) ;
 *  - contenu minimal (référence, objet, identifiant) : le détail est relu par l'API, avec les
 *    droits du destinataire au moment où il ouvre le ticket.
 */
abstract class TicketNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly Ticket $ticket)
    {
        $this->onQueue('high');
        $this->afterCommit();
    }

    /**
     * Canaux communs : base de données toujours, diffusion temps réel si elle est configurée.
     *
     * @return list<string>
     */
    protected function inApp(): array
    {
        // « null » et « log » ne diffusent rien : inutile de créer des jobs de diffusion.
        return in_array(config('broadcasting.default'), ['reverb', 'pusher', 'ably'], true)
            ? ['database', 'broadcast']
            : ['database'];
    }

    /**
     * Message temps réel minimal : la cloche se rafraîchit en relisant l'API.
     *
     * @return array{kind: string, ticket: string}
     */
    public function toBroadcast(object $notifiable): array
    {
        return ['kind' => $this->kind(), 'ticket' => $this->ticket->ulid];
    }

    /** Type stable exposé au front (« assigned », « sla_breach »…). */
    abstract public function kind(): string;

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'ticket' => [
                'id' => $this->ticket->ulid,
                'reference' => $this->ticket->reference,
                'subject' => $this->ticket->subject,
            ],
            ...$this->extra(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function extra(): array
    {
        return [];
    }
}
