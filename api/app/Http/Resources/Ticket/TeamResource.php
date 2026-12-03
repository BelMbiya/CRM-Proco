<?php

namespace App\Http\Resources\Ticket;

use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Équipe et membres assignables. Minimisation des données : ni e-mail ni identifiant interne.
 *
 * @mixin Team
 */
class TeamResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'members' => UserSummaryResource::collection($this->whenLoaded('members')),
        ];
    }
}
