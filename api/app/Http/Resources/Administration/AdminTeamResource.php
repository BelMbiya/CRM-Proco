<?php

namespace App\Http\Resources\Administration;

use App\Http\Resources\Ticket\UserSummaryResource;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Team
 */
class AdminTeamResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'supervisor' => $this->supervisor_id === null ? null : new UserSummaryResource($this->whenLoaded('supervisor')),
            'members' => UserSummaryResource::collection($this->whenLoaded('members')),
            'open_tickets_count' => (int) ($this->open_tickets_count ?? 0),
            // Catégories proposées aux agents de l'équipe (rattachement propre, US-3.1).
            'categories' => CategorySummaryResource::collection($this->categories),
        ];
    }
}
