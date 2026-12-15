<?php

namespace App\Jobs;

use App\Models\CampaignExport;
use App\Services\Campaigns\CampaignExporter;
use App\Support\BackgroundWork;
use App\Support\QueueTopology;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Export Excel des résultats d'une campagne (US-3.7) — connexion longue dédiée.
 */
class GenerateCampaignExport implements ShouldQueue
{
    use Queueable;

    /** Un export raté n'est pas rejoué en boucle : l'utilisateur relance une demande. */
    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $exportId)
    {
        $this->onConnection(QueueTopology::longConnection());
        $this->onQueue(QueueTopology::LONG_QUEUE);
        $this->afterCommit();
    }

    public function handle(CampaignExporter $exporter): void
    {
        // Prise en charge atomique : une demande déjà prise, mise en échec ou supprimée est ignorée.
        $export = CampaignExport::claim($this->exportId)?->load(['user', 'campaign']);

        if ($export === null) {
            return;
        }

        try {
            $exporter->write($export);
        } catch (Throwable $e) {
            Log::error('Échec d\'un export de résultats de campagne.', ['export' => $export->ulid, 'exception' => $e]);
            $export->forceFill(['status' => CampaignExport::FAILED, 'error' => 'La génération a échoué. Relancez l\'export.'])->save();
        }
    }

    /**
     * Job tué (délai dépassé, worker arrêté) ou exception non rattrapée : la demande passe en échec
     * au lieu de rester « en cours » indéfiniment côté interface.
     */
    public function failed(?Throwable $exception): void
    {
        CampaignExport::markFailed($this->exportId, BackgroundWork::INTERRUPTED);
    }
}
