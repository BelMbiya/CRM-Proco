<?php

namespace App\Jobs;

use App\Models\TicketExport;
use App\Services\Tickets\TicketExporter;
use App\Support\BackgroundWork;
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
        // Prise en charge atomique : une demande déjà prise, mise en échec ou supprimée est ignorée.
        $export = TicketExport::claim($this->exportId)?->load('user');

        if ($export === null) {
            return;
        }

        try {
            $exporter->write($export);
        } catch (Throwable $e) {
            Log::error('Échec de génération d\'un export de tickets.', ['export' => $export->ulid, 'exception' => $e]);
            $export->forceFill(['status' => TicketExport::FAILED, 'error' => 'La génération a échoué. Relancez l\'export.'])->save();
        }
    }

    /**
     * Job tué (délai dépassé, worker arrêté) ou exception non rattrapée : la demande passe en échec
     * au lieu de rester « en cours » indéfiniment côté interface.
     */
    public function failed(?Throwable $exception): void
    {
        TicketExport::markFailed($this->exportId, BackgroundWork::INTERRUPTED);
    }
}
