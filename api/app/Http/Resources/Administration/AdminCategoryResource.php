<?php

namespace App\Http\Resources\Administration;

use App\Http\Resources\Ticket\TeamResource;
use App\Models\TicketCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Catégorie vue par l'administration : état, position et usage (une catégorie utilisée
 * ne se supprime pas, l'écran le sait d'avance).
 *
 * @mixin TicketCategory
 */
class AdminCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'parent_id' => $this->parent_id === null ? null : $this->parent?->ulid,
            'position' => $this->position,
            'is_active' => $this->is_active,
            'tickets_count' => (int) ($this->tickets_count ?? 0),
            // Équipes rattachées en propre (vide = héritées du parent, ou ouverte à toutes).
            'teams' => TeamResource::collection($this->teams),
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }
}
