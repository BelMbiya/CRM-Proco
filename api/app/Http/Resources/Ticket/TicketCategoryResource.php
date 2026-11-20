<?php

namespace App\Http\Resources\Ticket;

use App\Models\TicketCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Nœud de l'arbre des catégories (deux niveaux : les enfants n'ont pas d'enfants).
 *
 * @mixin TicketCategory
 */
class TicketCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }
}
