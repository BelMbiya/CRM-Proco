<?php

namespace App\Http\Resources\Campaigns;

use App\Domain\Shared\PhoneNumber;
use App\Models\CampaignContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contact d'une liste d'appels (identifiant public ULID ; jamais l'identifiant interne).
 *
 * @mixin CampaignContact
 */
class CampaignContactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'phone' => $this->phone,
            'phone_display' => PhoneNumber::fromE164($this->phone)->international(),
            'name' => $this->name,
            /** @var 'pending'|'in_progress'|'callback'|'completed'|'refused'|'invalid'|'out_of_target'|'exhausted' */
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'attempts' => $this->attempts,
            'callback_at' => $this->callback_at?->toIso8601String(),
            'last_outcome' => $this->last_outcome,
        ];
    }
}
