<?php

namespace App\Jobs;

use App\Models\ContactImport;
use App\Services\Campaigns\ContactListImporter;
use App\Support\QueueTopology;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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
        $import = ContactImport::query()->find($this->importId);

        if ($import !== null && $import->status === ContactImport::PENDING) {
            $importer->run($import);
        }
    }
}
