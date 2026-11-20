<?php

namespace App\Data\Tickets;

use App\Models\Ticket;

final readonly class CreateTicketResult
{
    public function __construct(
        public Ticket $ticket,
        public bool $replayed,
    ) {}
}
