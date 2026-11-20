<?php

namespace App\Data\Tickets;

use App\Domain\Ticket\TicketChannel;
use App\Domain\Ticket\TicketPriority;
use App\Models\Customer;
use App\Models\Team;
use App\Models\TicketCategory;

final readonly class CreateTicketData
{
    public function __construct(
        public Customer $customer,
        public TicketCategory $category,
        public Team $team,
        public TicketChannel $channel,
        public TicketPriority $priority,
        public string $subject,
        public string $description,
        public ?string $idempotencyKey = null,
    ) {}

    /**
     * Empreinte du contenu : une même clé d'idempotence rejouée avec un autre contenu est une erreur.
     */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            $this->customer->ulid,
            $this->category->ulid,
            $this->team->ulid,
            $this->channel->value,
            $this->priority->value,
            $this->subject,
            $this->description,
        ], JSON_THROW_ON_ERROR));
    }
}
