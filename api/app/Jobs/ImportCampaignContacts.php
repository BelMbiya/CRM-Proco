<?php

namespace App\Jobs;

use App\Models\ContactImport;
use App\Services\Campaigns\ContactListImporter;
use App\Support\BackgroundWork;
use App\Support\QueueTopology;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Import d'une liste d'appels (US-3.4) : traitement long → connexion longue dédiée.
 */
class ImportCampaignContacts implements ShouldQueue
{
    use Queueable;

    /** Un import raté n'est pas rejoué : le rapport l'indique, l'utilisateur relance. */
    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $importId)
    {
        $this->onConnection(QueueTopology::longConnection());
        $this->onQueue(QueueTopology::LONG_QUEUE);
        $this->afterCommit();
    }

    public function handle(ContactListImporter $importer): void
    {
        // Prise en charge atomique : une demande déjà prise, mise en échec ou supprimée est ignorée.
        $import = ContactImport::claim($this->importId);

        if ($import !== null) {
            $importer->run($import);
        }
    }

    /**
     * Job tué (délai dépassé, worker arrêté) ou exception non rattrapée : la demande passe en échec
     * au lieu de rester « en cours » indéfiniment côté interface.
     */
    public function failed(?Throwable $exception): void
    {
        ContactImport::markFailed($this->importId, BackgroundWork::INTERRUPTED);
    }
}
