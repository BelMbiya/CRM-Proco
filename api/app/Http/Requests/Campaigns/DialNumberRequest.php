<?php

namespace App\Http\Requests\Campaigns;

use App\Models\Campaign;
use Illuminate\Support\Facades\Gate;

/**
 * Numéro saisi par l'agent au poste d'appel : mêmes règles que l'ajout d'un contact (numéro
 * normalisé, nom facultatif), mais réservé à qui passe les appels de la campagne.
 */
class DialNumberRequest extends StoreCampaignContactRequest
{
    public function authorize(): bool
    {
        $campaign = $this->route('campaign');

        if (! $campaign instanceof Campaign) {
            return false;
        }

        // Réponse de la politique telle quelle : 404 hors périmètre (pas d'énumération), 403 sinon.
        Gate::authorize('call', $campaign);

        return true;
    }
}
