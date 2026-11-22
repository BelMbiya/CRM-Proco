<?php

namespace App\Jobs;

use App\Models\TicketExport;
use App\Services\Tickets\TicketExporter;
use App\Support\QueueTopology;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Préparation d'un gros export hors du cycle requête/réponse (aucun worker HTTP bloqué).
 * Distribué après commit : le worker ne peut pas lire une demande encore invisible.
 */
class GenerateTicketExport implements ShouldQueue
{
    use Queueable;

    /** Un export raté n'est pas rejoué en boucle : l'utilisateur relance une demande. */
    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $exportId)
    {
        // Connexion longue : son `retry_after` dépasse $timeout (sinon un 2e worker le reprendrait en cours).
        $this->onConnection(QueueTopology::longConnection());
        $this->onQueue(QueueTopology::LONG_QUEUE);
        $this->afterCommit();
    }

    public function handle(TicketExporter $exporter): void
    {
        $export = TicketExport::query()->with('user')->find($this->exportId);

        if ($export === null || $export->status !== TicketExport::PENDING) {
            return;
        }

        $export->forceFill(['status' => TicketExport::PROCESSING])->save();

        try {
            $exporter->write($export);
        } catch (Throwable $e) {
            Log::error('Échec de génération d\'un export de tickets.', ['export' => $export->ulid, 'exception' => $e]);
            $export->forceFill(['status' => TicketExport::FAILED, 'error' => 'La génération a échoué. Relancez l\'export.'])->save();
        }
    }
}
