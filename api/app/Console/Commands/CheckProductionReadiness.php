<?php

namespace App\Console\Commands;

use App\Support\ProductionReadiness;
use Illuminate\Console\Command;

/**
 * Diagnostic de configuration avant mise en production (à lancer dans la CI de déploiement).
 * En console, l'application démarre même mal configurée, justement pour permettre ce diagnostic.
 */
class CheckProductionReadiness extends Command
{
    protected $signature = 'crm:check-production';

    protected $description = 'Vérifie que la configuration est sûre pour la production';

    public function handle(ProductionReadiness $readiness): int
    {
        $violations = $readiness->violations();

        foreach ($readiness->warnings() as $warning) {
            $this->components->warn($warning);
        }

        if ($violations === []) {
            $this->components->info('Configuration conforme pour la production.');

            return self::SUCCESS;
        }

        $this->components->error('Configuration non conforme :');

        foreach ($violations as $violation) {
            $this->components->bulletList([$violation]);
        }

        return self::FAILURE;
    }
}
