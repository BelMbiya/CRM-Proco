<?php

namespace App\Notifications\Tickets;

use App\Models\Ticket;

/**
 * Activité sur un ticket qui me concerne : assignation, commentaire, réouverture.
 * Uniquement dans l'application (pas d'e-mail : volume élevé, l'agent est connecté).
 */
class TicketActivityNotification extends TicketNotification
{
    public const KINDS = ['assigned', 'commented', 'reopened'];

    /**
     * @param  array<string, scalar>  $details  précisions sans donnée personnelle (ex. `internal`)
     */
    public function __construct(
        Ticket $ticket,
        public readonly string $kind,
        public readonly ?string $actorName,
        public readonly array $details = [],
    ) {
        parent::__construct($ticket);
    }

    public function kind(): string
    {
        return $this->kind;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->inApp();
    }

    protected function extra(): array
    {
        return ['actor' => $this->actorName, ...$this->details];
    }
}
