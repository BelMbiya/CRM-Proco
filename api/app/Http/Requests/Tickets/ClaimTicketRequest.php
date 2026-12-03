<?php

namespace App\Http\Requests\Tickets;

class ClaimTicketRequest extends TicketActionRequest
{
    protected function ability(): string
    {
        return 'claim';
    }
}
