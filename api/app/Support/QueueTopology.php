<?php

namespace App\Support;

/**
 * Topologie des files d'attente (source unique, utilisée par les jobs, les workers de dev et la
 * documentation d'exploitation).
 *
 * - Connexion standard (`database` ou `redis`) : files `high`, `default`, `low` ; workers lancés
 *   avec `--timeout=120`, donc `retry_after` > 120 s pour qu'un job en cours ne soit jamais repris.
 * - Connexion LONGUE (`database-long` ou `redis-long`) : file `long`, traitements de plusieurs
 *   minutes (exports, imports, rapports). `retry_after` plus grand, isolé : un job long n'impose
 *   pas un délai de reprise de 15 min aux e-mails et alertes en cas de panne d'un worker.
 *
 * Le pilote suit QUEUE_CONNECTION à l'exécution : Redis s'il est configuré, sinon la base (repli).
 */
final class QueueTopology
{
    public const WORKER_TIMEOUT = 120;

    public const LONG_QUEUE = 'long';

    public static function longConnection(): string
    {
        return match (config('queue.default')) {
            'redis' => 'redis-long',
            // Sans worker (tests, dépannage) : exécution immédiate, comme le reste de l'application.
            'sync' => 'sync',
            default => 'database-long',
        };
    }
}
