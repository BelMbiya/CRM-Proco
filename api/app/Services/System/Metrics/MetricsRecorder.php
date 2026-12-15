<?php

namespace App\Services\System\Metrics;

use DateTimeInterface;

/**
 * Collecte des métriques HTTP (US-4.3). Abstraction (DIP) : implémentation sur le cache partagé
 * (Redis en production, compteurs atomiques), remplaçable sans toucher au middleware.
 */
interface MetricsRecorder
{
    public function recordRequest(int $status, float $durationMs): void;

    public function sample(DateTimeInterface $minute): MinuteSample;
}
