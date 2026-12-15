<?php

namespace App\Http\Resources\System;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * État de santé et métriques (US-4.3). Types explicites : ils alimentent le contrat OpenAPI,
 * donc les types TypeScript du front.
 *
 * @property array{
 *     report: array{status: string, checked_at: string, checks: list<array{key: string, label: string, status: string, summary: string, details: array<string, mixed>}>},
 *     environment: array{app_version: string, php_version: string, environment: string},
 *     series: array{range: string, step_seconds: int, points: list<array{t: string, requests: int, errors_4xx: int, errors_5xx: int, p50_ms: int|null, p95_ms: int|null, queue_depth: int}>}
 * } $resource
 */
class SystemHealthResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $report = $this->resource['report'];

        return [
            /** @var 'ok'|'warning'|'critical' */
            'status' => $report['status'],
            'checked_at' => $report['checked_at'],
            /** @var list<array{key: 'database'|'queues'|'scheduler'|'backups'|'disk'|'realtime', label: string, status: 'ok'|'warning'|'critical', summary: string, details: array<string, mixed>}> */
            'checks' => $report['checks'],
            /** @var array{app_version: string, php_version: string, environment: string} */
            'environment' => $this->resource['environment'],
            /** @var array{range: '24h'|'7d', step_seconds: int, points: list<array{t: string, requests: int, errors_4xx: int, errors_5xx: int, p50_ms: int|null, p95_ms: int|null, queue_depth: int}>} */
            'series' => $this->resource['series'],
        ];
    }
}
