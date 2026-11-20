<?php

namespace App\Http\Resources\Ticket;

use App\Domain\Ticket\TicketTransition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Action de statut proposée à l'utilisateur courant.
 *
 * @property TicketTransition $resource
 */
class AllowedTransitionResource extends JsonResource
{
    /**
     * @return array{value: string, label: string, requires_reason: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'value' => $this->resource->value,
            'label' => $this->resource->label(),
            'requires_reason' => $this->resource->requiresReason(),
        ];
    }
}
