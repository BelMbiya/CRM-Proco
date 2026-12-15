<?php

namespace App\Services\System\Metrics;

/**
 * Histogramme de latence à seaux fixes : des compteurs additionnables (par minute, puis par plage),
 * d'où l'on tire p50 / p95 sans conserver chaque mesure.
 */
final class LatencyHistogram
{
    /** Bornes supérieures des seaux, en millisecondes ; le dernier seau est « au-delà ». */
    public const BOUNDS = [50, 100, 250, 500, 1000, 2500, 5000];

    /** Nombre de seaux (bornes + seau « au-delà »). */
    public const SIZE = 8;

    /** Valeur affichée pour le seau « au-delà » de la dernière borne. */
    private const OVERFLOW_MS = 10000;

    public static function bucketOf(float $durationMs): int
    {
        foreach (self::BOUNDS as $index => $bound) {
            if ($durationMs <= $bound) {
                return $index;
            }
        }

        return self::SIZE - 1;
    }

    /**
     * Percentile estimé (0 < $percentile ≤ 1), en ms : interpolation linéaire entre les bornes du
     * seau qui contient le rang (méthode de Prometheus). Erreur maximale : la largeur du seau, mais
     * l'estimation n'est plus systématiquement arrondie à la borne haute.
     * Au-delà de la dernière borne : OVERFLOW_MS (« plus de 5 s », valeur non interpolable).
     *
     * @param  list<int>  $buckets
     */
    public static function percentile(array $buckets, float $percentile): ?int
    {
        $total = array_sum($buckets);

        if ($total === 0) {
            return null;
        }

        $rank = $percentile * $total;
        $cumulative = 0;

        foreach ($buckets as $index => $count) {
            if ($count > 0 && $cumulative + $count >= $rank) {
                if (! isset(self::BOUNDS[$index])) {
                    return self::OVERFLOW_MS;
                }

                $lower = $index === 0 ? 0 : self::BOUNDS[$index - 1];
                $upper = self::BOUNDS[$index];

                return (int) round($lower + ($upper - $lower) * ($rank - $cumulative) / $count);
            }

            $cumulative += $count;
        }

        return self::OVERFLOW_MS;
    }

    /**
     * @param  list<list<int>>  $histograms
     * @return list<int>
     */
    public static function merge(array $histograms): array
    {
        $merged = array_fill(0, self::SIZE, 0);

        foreach ($histograms as $histogram) {
            foreach ($histogram as $index => $count) {
                if ($index < self::SIZE) {
                    $merged[$index] += $count;
                }
            }
        }

        return $merged;
    }
}
