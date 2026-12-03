<?php

namespace App\Domain\Ticket\States;

use App\Domain\Ticket\TicketStatus;

/** En cours de traitement par l'agent. */
final class InProgressState extends TicketState
{
    protected const TRANSITIONS = [
        'wait_for_customer' => TicketStatus::WaitingCustomer,
        'wait_for_third_party' => TicketStatus::WaitingThirdParty,
        'resolve' => TicketStatus::Resolved,
    ];

    public function status(): TicketStatus
    {
        return TicketStatus::InProgress;
    }
}
