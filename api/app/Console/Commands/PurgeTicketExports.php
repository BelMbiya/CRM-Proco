<?php

namespace App\Console\Commands;

use App\Models\TicketExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Supprime les exports expirés et leurs fichiers (planifiée chaque heure) : aucune donnée
 * client ne traîne sur disque au-delà des 24 h annoncées.
 */
class PurgeTicketExports extends Command
{
    protected $signature = 'crm:purge-ticket-exports';

    protected $description = 'Supprime les exports de tickets expirés et leurs fichiers';

    public function handle(): int
    {
        $purged = 0;

        TicketExport::query()->where('expires_at', '<=', now())->lazyById(200)->each(function (TicketExport $export) use (&$purged): void {
            if ($export->path !== null) {
                Storage::disk(TicketExport::DISK)->delete($export->path);
            }

            $export->delete();
            $purged++;
        });

        $this->components->info("{$purged} export(s) expiré(s) supprimé(s).");

        return self::SUCCESS;
    }
}
