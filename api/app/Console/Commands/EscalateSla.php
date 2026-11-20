<?php

namespace App\Console\Commands;

use App\Services\Tickets\SlaEscalator;
use Illuminate\Console\Command;

/**
 * Escalade SLA (US-2.2) : planifiée chaque minute, sur un seul serveur, sans chevauchement.
 */
class EscalateSla extends Command
{
    protected $signature = 'crm:sla-escalate';

    protected $description = 'Envoie les alertes d\'approche et de dépassement des délais SLA';

    public function handle(SlaEscalator $escalator): int
    {
        $counts = $escalator->run();

        if ($counts['warnings'] + $counts['breaches'] > 0) {
            $this->components->info("{$counts['warnings']} alerte(s) d'approche, {$counts['breaches']} dépassement(s).");
        }

        return self::SUCCESS;
    }
}
