<?php

namespace App\Domain\Ticket\States;

use App\Domain\Ticket\TicketStatus;

/** Clôturé : état terminal. Un problème qui revient fait l'objet d'un nouveau ticket lié. */
final class ClosedState extends TicketState
{
    public function status(): TicketStatus
    {
        return TicketStatus::Closed;
    }
}
