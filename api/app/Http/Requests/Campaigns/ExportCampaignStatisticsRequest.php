<?php

namespace App\Http\Requests\Campaigns;

use App\Enums\Permission;

/**
 * Export des statistiques : mêmes filtres et même périmètre que l'écran. Le pilotage doit en plus
 * détenir `campaigns.export` ; un agent n'exporte que ses propres chiffres (filtre imposé).
 */
class ExportCampaignStatisticsRequest extends CampaignStatisticsRequest
{
    public function authorize(): bool
    {
        return parent::authorize()
            && (! $this->managesCampaigns() || ($this->user()?->can(Permission::CampaignsExport->value) ?? false));
    }
}
