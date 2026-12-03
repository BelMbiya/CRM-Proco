<?php

namespace App\Http\Requests\Campaigns;

use App\Enums\Permission;

/**
 * Demander l'export Excel des appels : mêmes filtres et même périmètre que la liste. Pilotage :
 * `campaigns.export` en plus ; agent : uniquement ses propres appels (filtre imposé).
 */
class StoreCampaignExportRequest extends CampaignResultsRequest
{
    public function authorize(): bool
    {
        return parent::authorize()
            && (! $this->managesCampaigns() || ($this->user()?->can(Permission::CampaignsExport->value) ?? false));
    }
}
