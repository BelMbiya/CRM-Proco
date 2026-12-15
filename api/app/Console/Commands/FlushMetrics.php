<?php

namespace App\Console\Commands;

use App\Services\System\Metrics\MetricsRecorder;
use App\Services\System\Metrics\WritesMetricPoints;
use App\Services\System\QueueInspector;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Agrège chaque minute les compteurs du cache dans system_metric_points (planifiée chaque minute) :
 *  - relit les 10 dernières minutes complètes : un passage manqué est rattrapé ;
 *  - upsert sur la minute : rejouer la commande ne compte jamais deux fois (valeurs recopiées, pas additionnées) ;
 *  - laisse le battement du planificateur lu par l'écran Supervision ;
 *  - purge les points de plus de 30 jours.
 */
class FlushMetrics extends Command
{
    public const HEARTBEAT_KEY = 'crm:scheduler:heartbeat';

    private const LOOKBACK_MINUTES = 10;

    private const RETENTION_DAYS = 30;

    protected $signature = 'crm:metrics:flush';

    protected $description = 'Agrège les métriques HTTP de la minute écoulée et note le battement du planificateur';

    public function handle(MetricsRecorder $metrics, QueueInspector $queues): int
    {
        $current = Carbon::now()->startOfMinute();
        $rows = [];
        // Repli base : les compteurs sont déjà dans la table, seule la profondeur des files manque.
        $direct = $metrics instanceof WritesMetricPoints;

        for ($offset = $direct ? 1 : self::LOOKBACK_MINUTES; $offset >= 1; $offset--) {
            $minute = $current->copy()->subMinutes($offset);
            $sample = $metrics->sample($minute);
            $isLast = $offset === 1;

            // Minute sans requête : on n'écrit que la dernière (profondeur des files continue).
            if ($sample->isEmpty() && ! $isLast) {
                continue;
            }

            $row = ['minute' => $minute->toIso8601String()];

            if (! $direct) {
                $row += [
                    'requests' => $sample->requests,
                    'errors_4xx' => $sample->errors4xx,
                    'errors_5xx' => $sample->errors5xx,
                    'latency_buckets' => '{'.implode(',', $sample->latencyBuckets).'}',
                ];
            }

            if ($isLast) {
                $row['queue_depth'] = array_sum($queues->depth());
            }

            $rows[] = $row;
        }

        foreach ($rows as $row) {
            $columns = array_values(array_diff(array_keys($row), ['minute']));
            DB::table('system_metric_points')->upsert([$row], ['minute'], $columns);
        }

        DB::table('system_metric_points')->where('minute', '<', Carbon::now()->subDays(self::RETENTION_DAYS))->delete();

        Cache::forever(self::HEARTBEAT_KEY, Carbon::now()->toIso8601String());

        return self::SUCCESS;
    }
}
