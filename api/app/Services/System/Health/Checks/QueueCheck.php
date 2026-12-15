<?php

namespace App\Services\System\Health\Checks;

use App\Services\System\Health\CheckResult;
use App\Services\System\Health\HealthCheck;
use App\Services\System\QueueInspector;

/**
 * Files d'attente : un job prêt qui attend depuis plus de 5 minutes signifie qu'aucun worker
 * n'écoute sa file (exports, imports, e-mails, alertes bloqués).
 */
class QueueCheck implements HealthCheck
{
    private const STALLED_SECONDS = 300;

    private const BACKLOG = 1000;

    public function __construct(private readonly QueueInspector $queues) {}

    public function key(): string
    {
        return 'queues';
    }

    public function label(): string
    {
        return 'Files de traitement';
    }

    /** Durée lisible : « 12 min », « 3 h 05 », « 10 j ». */
    public static function duration(int $seconds): string
    {
        return match (true) {
            $seconds < 3600 => intdiv($seconds, 60).' min',
            $seconds < 86400 => sprintf('%d h %02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60)),
            default => intdiv($seconds, 86400).' j',
        };
    }

    public function run(): CheckResult
    {
        $failed = $this->queues->failedSince(24);

        if ($this->queues->isSynchronous()) {
            $details = ['depth' => [], 'oldest_pending_seconds' => null, 'failed_last_24h' => $failed];

            return $failed > 0
                ? CheckResult::warning("{$failed} traitement(s) en échec ces dernières 24 h.", $details)
                : CheckResult::ok('Exécution immédiate (QUEUE_CONNECTION=sync, sans worker).', $details);
        }

        $depth = $this->queues->depth();
        $oldest = $this->queues->oldestPendingSeconds();
        $worst = $oldest === [] ? null : max($oldest);
        $details = ['depth' => $depth, 'oldest_pending_seconds' => $worst, 'failed_last_24h' => $failed];

        if ($worst !== null && $worst > self::STALLED_SECONDS) {
            $stalled = array_keys(array_filter($oldest, fn (int $age) => $age > self::STALLED_SECONDS));

            return CheckResult::critical(sprintf(
                'Des traitements attendent depuis %s : aucun worker ne traite la file %s.',
                self::duration($worst),
                implode(', ', array_map(fn (string $queue) => "« {$queue} »", $stalled)),
            ), $details);
        }

        if ($failed > 0) {
            return CheckResult::warning("{$failed} traitement(s) en échec ces dernières 24 h.", $details);
        }

        if (array_sum($depth) > self::BACKLOG) {
            return CheckResult::warning(array_sum($depth).' traitements en attente : les workers ne suivent pas.', $details);
        }

        return CheckResult::ok(array_sum($depth).' traitement(s) en attente.', $details);
    }
}
