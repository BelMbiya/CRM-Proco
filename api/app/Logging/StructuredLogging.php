<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

/**
 * « tap » des canaux de log (config/logging.php) : masquage des données sensibles partout.
 * Le format (JSON ou texte) reste celui du canal.
 */
final class StructuredLogging
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof Monolog) {
            // Ajouté en dernier = exécuté en premier : le masquage précède tout autre processeur.
            $monolog->pushProcessor(new RedactSensitiveData);
        }
    }
}
