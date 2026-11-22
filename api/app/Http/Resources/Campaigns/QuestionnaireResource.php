<?php

namespace App\Http\Resources\Campaigns;

use App\Models\Questionnaire;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Questionnaire : brouillon en cours et dernière version publiée (null si aucun).
 *
 * @mixin Questionnaire
 */
class QuestionnaireResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'description' => $this->description,
            'archived' => $this->archived_at !== null,
            'draft' => $this->draft === null ? null : new QuestionnaireVersionResource($this->draft),
            'published' => $this->published === null ? null : new QuestionnaireVersionResource($this->published),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
