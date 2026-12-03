<?php

namespace App\Http\Resources\Campaigns;

use App\Domain\Campaign\CampaignTransition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Action permise sur une campagne (valeur technique + libellé du bouton).
 *
 * @property CampaignTransition $resource
 */
class CampaignTransitionResource extends JsonResource
{
    /**
     * @return array{value: string, label: string}
     */
    public function toArray(Request $request): array
    {
        return ['value' => $this->resource->value, 'label' => $this->resource->label()];
    }
}
