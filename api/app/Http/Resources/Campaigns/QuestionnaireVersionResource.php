<?php

namespace App\Http\Resources\Campaigns;

use App\Models\QuestionnaireVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Version d'un questionnaire (brouillon ou publiée), avec sa définition.
 *
 * @mixin QuestionnaireVersion
 */
class QuestionnaireVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'number' => $this->number,
            'status' => $this->status,
            /** Questions, options, actions et conditions (voir App\Domain\Campaign\QuestionnaireDefinition). */
            'definition' => $this->definitionData(),
            'lock_version' => $this->lock_version,
            'published_at' => $this->published_at?->toIso8601String(),
            'published_by' => $this->whenLoaded('publisher', fn () => $this->publisher?->name),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
