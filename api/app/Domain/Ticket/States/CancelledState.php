<?php

namespace App\Domain\Ticket\States;

use App\Domain\Ticket\TicketStatus;

/** Annulé (doublon, erreur de saisie…) : état terminal. */
final class CancelledState extends TicketState
{
    public function status(): TicketStatus
    {
        return TicketStatus::Cancelled;
    }
}
