<?php

namespace App\Http\Resources\Campaigns;

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CallWindow;
use App\Domain\Campaign\CampaignLifecycle;
use App\Domain\Campaign\CampaignStatus;
use App\Enums\Setting;
use App\Http\Resources\Ticket\TeamResource;
use App\Models\Campaign;
use App\Models\User;
use App\Policies\CampaignPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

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
            // Poste d'appel : campagne active ET droit d'appeler pour l'une de ses équipes.
            'can_call' => $actor !== null && $this->status === CampaignStatus::Active && Gate::forUser($actor)->allows('call', $this->resource),
            /**
             * Poste d'appel expliqué : `access` dit pourquoi l'utilisateur ne l'a pas (null = il l'a),
             * `window` si les appels sont ouverts maintenant et `opens_at` quand ils ouvriront.
             *
             * @var array{access: 'not_active'|'no_permission'|'not_in_team'|null, window: 'open'|'not_started'|'outside_hours'|'ended', opens_at: string|null}
             */
            'calling' => $this->calling($actor),
            'activated_at' => $this->activated_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array{access: 'not_active'|'no_permission'|'not_in_team'|null, window: 'open'|'not_started'|'outside_hours'|'ended', opens_at: string|null}
     */
    private function calling(?User $actor): array
    {
        $timezone = (string) app(SettingsRepository::class)->get(Setting::Timezone);
        $window = CallWindow::of($this->resource, CarbonImmutable::now($timezone));

        return [
            'access' => $actor === null ? 'no_permission' : CampaignPolicy::callBlocker($actor, $this->resource),
            'window' => $window->state,
            'opens_at' => $window->opensAt?->toIso8601String(),
        ];
    }
}
