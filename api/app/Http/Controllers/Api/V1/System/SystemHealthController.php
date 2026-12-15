<?php

namespace App\Http\Controllers\Api\V1\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\System\ShowSystemHealthRequest;
use App\Http\Resources\System\SystemHealthResource;
use App\Services\System\Health\SystemHealth;
use App\Services\System\Metrics\MetricsSeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Supervision (US-4.3) : état de santé et métriques, pour le super-administrateur.
 * Résultats mis en cache quelques secondes : l'écran se rafraîchit toutes les 30 s, et plusieurs
 * onglets ouverts ne multiplient pas les contrôles.
 */
class SystemHealthController extends Controller
{
    public const HEALTH_CACHE_KEY = 'crm:system-health';

    public function show(ShowSystemHealthRequest $request, SystemHealth $health, MetricsSeries $series): JsonResponse
    {
        $range = $request->range();

        return (new SystemHealthResource([
            'report' => Cache::remember(self::HEALTH_CACHE_KEY, 15, fn () => $health->report()),
            'environment' => [
                'app_version' => (string) config('crm.version'),
                'php_version' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
                'environment' => (string) app()->environment(),
            ],
            'series' => Cache::remember("crm:system-metrics:{$range}", 60, fn () => $series->for($range)),
        ]))->response()->header('Cache-Control', 'no-store');
    }
}
