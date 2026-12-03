<?php

namespace App\Domain\Ticket\Exceptions;

use App\Domain\Ticket\TicketStatus;
use App\Domain\Ticket\TicketTransition;
use DomainException;

/**
 * Transition interdite par le circuit des tickets (ex. résoudre un ticket « nouveau »).
 * Traduite en réponse HTTP 409 « invalid-ticket-transition ».
 */
final class InvalidTicketTransition extends DomainException
{
    public static function from(TicketStatus $status, TicketTransition $transition): self
    {
        return new self(sprintf(
            'Action « %s » impossible sur un ticket « %s ».',
            $transition->label(),
            $status->label(),
        ));
    }

    public static function notAssignable(TicketStatus $status): self
    {
        return new self(sprintf('Un ticket « %s » ne peut plus être assigné.', $status->label()));
    }
}
