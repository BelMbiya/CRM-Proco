<?php

namespace App\Console\Commands;

use App\Models\CampaignExport;
use App\Models\ContactImport;
use App\Models\TicketExport;
use App\Support\BackgroundWork;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Met en échec les demandes en arrière-plan bloquées (planifiée toutes les 5 minutes) :
 *  - jamais prises en charge (aucun worker sur la file) au-delà de `pending_timeout_minutes` ;
 *  - restées « en cours » au-delà de `processing_timeout_minutes` (worker tué sans passer par `failed()`).
 *
 * Chaque mise en échec est un UPDATE conditionnel sur l'état : une demande prise en charge ou terminée
 * entre-temps n'est jamais écrasée, et un job arrivé après coup ne la relance pas (prise atomique).
 */
class ReapStalledWork extends Command
{
    protected $signature = 'crm:reap-stalled-work';

    protected $description = 'Met en échec les exports et imports bloqués (jamais démarrés ou interrompus)';

    /** @var list<class-string<TicketExport|CampaignExport|ContactImport>> */
    private const MODELS = [TicketExport::class, CampaignExport::class, ContactImport::class];

    public function handle(): int
    {
        $pendingCutoff = now()->subMinutes((int) config('crm.background.pending_timeout_minutes'));
        $processingCutoff = now()->subMinutes((int) config('crm.background.processing_timeout_minutes'));
        $total = 0;

        foreach (self::MODELS as $model) {
            $neverStarted = $model::query()
                ->where('status', $model::PENDING)
                ->where('updated_at', '<', $pendingCutoff)
                ->update([...$model::failureAttributes(BackgroundWork::NEVER_STARTED), 'updated_at' => now()]);

            $interrupted = $model::query()
                ->where('status', $model::PROCESSING)
                ->where('updated_at', '<', $processingCutoff)
                ->update([...$model::failureAttributes(BackgroundWork::INTERRUPTED), 'updated_at' => now()]);

            if ($neverStarted + $interrupted > 0) {
                // Un worker absent ou tué est un incident d'exploitation : visible dans les logs.
                Log::warning('Demandes en arrière-plan bloquées mises en échec.', [
                    'type' => (new $model)->getTable(),
                    'never_started' => $neverStarted,
                    'interrupted' => $interrupted,
                ]);
            }

            $total += $neverStarted + $interrupted;
        }

        $this->components->info("{$total} demande(s) bloquée(s) mise(s) en échec.");

        return self::SUCCESS;
    }
}
