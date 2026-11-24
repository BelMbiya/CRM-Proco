<?php

namespace App\Console\Commands;

use App\Models\CampaignExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Supprime les exports de résultats de campagne expirés et leurs fichiers (planifiée chaque heure) :
 * les numéros d'abonnés ne restent pas sur disque au-delà des 24 h annoncées.
 */
class PurgeCampaignExports extends Command
{
    protected $signature = 'crm:purge-campaign-exports';

    protected $description = 'Supprime les exports de campagnes expirés et leurs fichiers';

    public function handle(): int
    {
        $purged = 0;

        CampaignExport::query()->where('expires_at', '<=', now())->lazyById(200)->each(function (CampaignExport $export) use (&$purged): void {
            if ($export->path !== null) {
                Storage::disk(CampaignExport::DISK)->delete($export->path);
            }

            $export->delete();
            $purged++;
        });

        $this->components->info("{$purged} export(s) de campagne expiré(s) supprimé(s).");

        return self::SUCCESS;
    }
}
