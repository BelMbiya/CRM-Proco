<?php

/*
 * Percentiles tirés d'un histogramme à seaux fixes : interpolation linéaire DANS le seau (méthode de
 * Prometheus, histogram_quantile), au lieu de renvoyer sa borne haute. Seaux : ≤50, ≤100, ≤250,
 * ≤500, ≤1000, ≤2500, ≤5000 ms, puis « au-delà ».
 */

use App\Services\System\Metrics\LatencyHistogram;

it('rien à calculer sans mesure', function () {
    expect(LatencyHistogram::percentile(array_fill(0, 8, 0), 0.95))->toBeNull();
});

it('interpole dans le premier seau (0 à 50 ms)', function () {
    $buckets = [10, 0, 0, 0, 0, 0, 0, 0];

    expect(LatencyHistogram::percentile($buckets, 0.5))->toBe(25)
        ->and(LatencyHistogram::percentile($buckets, 0.95))->toBe(48);
});

it('interpole entre les bornes du seau qui contient le rang', function () {
    // 5 requêtes entre 50 et 100 ms, 15 entre 100 et 250 ms.
    $buckets = [0, 5, 15, 0, 0, 0, 0, 0];

    // p50 : rang 10 → 5ᵉ des 15 du seau [100 ; 250] → 100 + 150 × 5/15 = 150 ms.
    expect(LatencyHistogram::percentile($buckets, 0.5))->toBe(150)
        // p95 : rang 19 → 14ᵉ des 15 → 100 + 150 × 14/15 = 240 ms (et non 250).
        ->and(LatencyHistogram::percentile($buckets, 0.95))->toBe(240);
});

it('reste dans les bornes du seau, sans jamais les dépasser', function (array $buckets, float $p, int $min, int $max) {
    expect(LatencyHistogram::percentile($buckets, $p))->toBeGreaterThanOrEqual($min)->toBeLessThanOrEqual($max);
})->with([
    'tout dans [250 ; 500]' => [[0, 0, 0, 7, 0, 0, 0, 0], 0.95, 250, 500],
    'tout dans [1 ; 2,5 s]' => [[0, 0, 0, 0, 0, 3, 0, 0], 0.5, 1000, 2500],
]);

it('signale au-delà de 5 s sans inventer de valeur précise', function () {
    expect(LatencyHistogram::percentile([0, 0, 0, 0, 0, 0, 0, 4], 0.95))->toBe(10000);
});
