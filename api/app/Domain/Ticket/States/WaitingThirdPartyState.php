<?php

namespace App\Domain\Ticket\States;

use App\Domain\Ticket\TicketStatus;

/** En attente d'un service interne ou d'un partenaire. */
final class WaitingThirdPartyState extends TicketState
{
    protected const TRANSITIONS = [
        'resume' => TicketStatus::InProgress,
    ];

    public function status(): TicketStatus
    {
        return TicketStatus::WaitingThirdParty;
    }
}
