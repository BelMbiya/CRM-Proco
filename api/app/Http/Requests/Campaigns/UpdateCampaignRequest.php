<?php

namespace App\Http\Requests\Campaigns;

/**
 * Modifier une campagne (champs envoyés seulement) + `version` lue par l'utilisateur (412 si périmée).
 */
class UpdateCampaignRequest extends CampaignRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:3', 'max:150', $this->uniqueName()],
            'sponsor' => ['sometimes', 'nullable', 'string', 'max:120'],
            'period_label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'starts_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'questionnaire_version_id' => ['sometimes', 'nullable', 'string', self::ULID, $this->publishedVersion()],
            'team_ids' => ['sometimes', 'array', 'list', 'max:50'],
            'team_ids.*' => ['required', 'string', 'distinct', $this->activeTeam()],
            'max_attempts' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'retry_delay_minutes' => ['sometimes', 'integer', 'min:5', 'max:10080'],
            'call_window' => ['sometimes', 'array:start,end'],
            'call_window.start' => ['required_with:call_window', self::TIME],
            'call_window.end' => ['required_with:call_window', self::TIME],
            'status' => ['prohibited'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
