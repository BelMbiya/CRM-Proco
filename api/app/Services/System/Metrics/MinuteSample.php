<?php

namespace App\Services\System\Metrics;

/**
 * Compteurs HTTP d'une minute.
 */
final readonly class MinuteSample
{
    /**
     * @param  list<int>  $latencyBuckets  voir LatencyHistogram
     */
    public function __construct(
        public int $requests,
        public int $errors4xx,
        public int $errors5xx,
        public array $latencyBuckets,
    ) {}

    public function isEmpty(): bool
    {
        return $this->requests === 0;
    }
}
