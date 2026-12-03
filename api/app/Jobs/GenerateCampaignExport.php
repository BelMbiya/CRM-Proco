<?php

namespace App\Jobs;

use App\Models\CampaignExport;
use App\Services\Campaigns\CampaignExporter;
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
        $export = CampaignExport::query()->with(['user', 'campaign'])->find($this->exportId);

        if ($export === null || $export->status !== CampaignExport::PENDING) {
            return;
        }

        $export->forceFill(['status' => CampaignExport::PROCESSING])->save();

        try {
            $exporter->write($export);
        } catch (Throwable $e) {
            Log::error('Échec d\'un export de résultats de campagne.', ['export' => $export->ulid, 'exception' => $e]);
            $export->forceFill(['status' => CampaignExport::FAILED, 'error' => 'La génération a échoué. Relancez l\'export.'])->save();
        }
    }
}
