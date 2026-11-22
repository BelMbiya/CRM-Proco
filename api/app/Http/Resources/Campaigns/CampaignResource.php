<?php

namespace App\Http\Resources\Campaigns;

use App\Domain\Campaign\CampaignLifecycle;
use App\Http\Resources\Ticket\TeamResource;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Campagne et actions permises (pilotage par le serveur : l'interface n'invente aucune règle).
 *
 * @mixin Campaign
 */
class CampaignResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $manages = $actor?->can('manage', Campaign::class) ?? false;
        $version = $this->questionnaireVersion;

        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'sponsor' => $this->sponsor,
            'period_label' => $this->period_label,
            'description' => $this->description,
            'starts_on' => $this->starts_on?->format('Y-m-d'),
            'ends_on' => $this->ends_on?->format('Y-m-d'),
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'questionnaire' => $version === null ? null : [
                'id' => $version->questionnaire->ulid,
                'name' => $version->questionnaire->name,
                'version_id' => $version->ulid,
                'number' => $version->number,
            ],
            'teams' => TeamResource::collection($this->teams),
            'max_attempts' => $this->max_attempts,
            'retry_delay_minutes' => $this->retry_delay_minutes,
            'call_window' => ['start' => substr($this->call_window_start, 0, 5), 'end' => substr($this->call_window_end, 0, 5)],
            'version' => $this->version,
            'allowed_transitions' => CampaignTransitionResource::collection($manages ? CampaignLifecycle::available($this->status) : []),
            'can_edit' => $manages && $this->status->isEditable(),
            'can_change_questionnaire' => $manages && $this->status->allowsQuestionnaireChange(),
            'activated_at' => $this->activated_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
