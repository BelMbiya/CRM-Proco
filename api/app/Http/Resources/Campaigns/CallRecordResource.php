<?php

namespace App\Http\Resources\Campaigns;

use App\Models\CallAttempt;
use App\Models\Campaign;
use Illuminate\Http\Request;

/**
 * Contenu complet du PV d'un appel : l'appel, la campagne et la version EXACTE du questionnaire
 * posée (les libellés du PV sont ceux entendus par le client, même si le questionnaire a évolué).
 *
 * @mixin CallAttempt
 */
class CallRecordResource extends CallAttemptResource
{
    public function __construct(CallAttempt $attempt, private readonly Campaign $campaign)
    {
        parent::__construct($attempt);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $version = $this->questionnaireVersion;

        return [
            ...parent::toArray($request),
            'campaign' => [
                'id' => $this->campaign->ulid,
                'name' => $this->campaign->name,
                'sponsor' => $this->campaign->sponsor,
                'period_label' => $this->campaign->period_label,
            ],
            'questionnaire' => [
                'version_id' => $version->ulid,
                'number' => $version->number,
                'name' => $version->questionnaire->name,
                'definition' => $version->definitionData(),
            ],
        ];
    }
}
