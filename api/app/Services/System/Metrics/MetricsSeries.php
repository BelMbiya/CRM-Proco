<?php

namespace App\Services\System\Metrics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Séries temporelles de l'écran Supervision, regroupées par pas fixe (5 min sur 24 h, 1 h sur 7 j).
 * Les pas sans activité sont présents à zéro : un trou dans la courbe signifie « aucune requête »,
 * jamais « donnée manquante ».
 */
class MetricsSeries
{
    public const RANGES = ['24h' => [86400, 300], '7d' => [604800, 3600]];

    /**
     * @return array{range: string, step_seconds: int, points: list<array{t: string, requests: int, errors_4xx: int, errors_5xx: int, p50_ms: int|null, p95_ms: int|null, queue_depth: int}>}
     */
    public function for(string $range): array
    {
        [$span, $step] = self::RANGES[$range];
        $end = intdiv(Carbon::now()->getTimestamp(), $step) * $step;
        $start = $end - $span + $step;

        $rows = DB::table('system_metric_points')
            ->where('minute', '>=', Carbon::createFromTimestamp($start))
            ->orderBy('minute')
            ->get(['minute', 'requests', 'errors_4xx', 'errors_5xx', 'latency_buckets', 'queue_depth']);

        $buckets = [];
        foreach ($rows as $row) {
            $slot = intdiv(Carbon::parse((string) $row->minute)->getTimestamp(), $step) * $step;
            $buckets[$slot][] = $row;
        }

        $points = [];
        for ($slot = $start; $slot <= $end; $slot += $step) {
            $points[] = $this->point($slot, $buckets[$slot] ?? []);
        }

        return ['range' => $range, 'step_seconds' => $step, 'points' => $points];
    }

    /**
     * @param  list<stdClass>  $rows
     * @return array{t: string, requests: int, errors_4xx: int, errors_5xx: int, p50_ms: int|null, p95_ms: int|null, queue_depth: int}
     */
    private function point(int $slot, array $rows): array
    {
        $latency = LatencyHistogram::merge(array_map(fn (stdClass $row) => $this->parseArray((string) $row->latency_buckets), $rows));

        return [
            't' => Carbon::createFromTimestamp($slot)->toIso8601String(),
            'requests' => (int) array_sum(array_map(fn (stdClass $row) => (int) $row->requests, $rows)),
            'errors_4xx' => (int) array_sum(array_map(fn (stdClass $row) => (int) $row->errors_4xx, $rows)),
            'errors_5xx' => (int) array_sum(array_map(fn (stdClass $row) => (int) $row->errors_5xx, $rows)),
            'p50_ms' => LatencyHistogram::percentile($latency, 0.5),
            'p95_ms' => LatencyHistogram::percentile($latency, 0.95),
            // Profondeur : le pic du pas (une file qui gonfle ne doit pas être lissée).
            'queue_depth' => $rows === [] ? 0 : max(array_map(fn (stdClass $row) => (int) $row->queue_depth, $rows)),
        ];
    }

    /**
     * Tableau PostgreSQL « {1,2,3} » → liste d'entiers.
     *
     * @return list<int>
     */
    private function parseArray(string $value): array
    {
        $inner = trim($value, '{}');

        return $inner === '' ? [] : array_map('intval', explode(',', $inner));
    }
}
