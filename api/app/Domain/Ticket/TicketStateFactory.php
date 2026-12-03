<?php

namespace App\Domain\Ticket;

use App\Domain\Ticket\States\AssignedState;
use App\Domain\Ticket\States\CancelledState;
use App\Domain\Ticket\States\ClosedState;
use App\Domain\Ticket\States\InProgressState;
use App\Domain\Ticket\States\NewState;
use App\Domain\Ticket\States\ResolvedState;
use App\Domain\Ticket\States\TicketState;
use App\Domain\Ticket\States\WaitingCustomerState;
use App\Domain\Ticket\States\WaitingThirdPartyState;

/**
 * Factory Method : objet d'état correspondant à un statut stocké.
 * `match` exhaustif : un nouveau statut sans classe d'état ne compile pas (erreur détectée par Larastan).
 */
final class TicketStateFactory
{
    public static function for(TicketStatus $status): TicketState
    {
        return match ($status) {
            TicketStatus::New => new NewState,
            TicketStatus::Assigned => new AssignedState,
            TicketStatus::InProgress => new InProgressState,
            TicketStatus::WaitingCustomer => new WaitingCustomerState,
            TicketStatus::WaitingThirdParty => new WaitingThirdPartyState,
            TicketStatus::Resolved => new ResolvedState,
            TicketStatus::Closed => new ClosedState,
            TicketStatus::Cancelled => new CancelledState,
        };
    }
}
