<?php

namespace App\Services\System\Health\Checks;

use App\Services\System\Health\CheckResult;
use App\Services\System\Health\HealthCheck;

/**
 * Espace disque du volume de l'application (journaux, pièces jointes, sauvegardes locales), plus les
 * volumes déclarés dans `crm.disk_check_paths`. Le plus contraint fait foi : sous WSL, le disque
 * d'Ubuntu (~1 To annoncé) n'est qu'un fichier posé sur un disque Windows, seule vraie limite.
 */
class DiskCheck implements HealthCheck
{
    private const WARNING_PERCENT = 15;

    private const CRITICAL_PERCENT = 5;

    public function key(): string
    {
        return 'disk';
    }

    public function label(): string
    {
        return 'Espace disque';
    }

    public function run(): CheckResult
    {
        $appPath = storage_path();
        /** @var array<string, string> $extra libellé → chemin */
        $extra = (array) config('crm.disk_check_paths', []);

        $worst = null;
        foreach (['' => $appPath] + $extra as $label => $path) {
            $label = $label === '' ? null : $label;
            $space = $this->space($path);
            if ($space === null) {
                return CheckResult::warning($label === null ? 'Espace disque illisible.' : "Espace disque illisible : {$label}.");
            }

            [$free, $total] = $space;
            $percent = round($free / $total * 100, 1);
            if ($worst === null || $percent < $worst['percent']) {
                $worst = ['label' => $label, 'free' => $free, 'total' => $total, 'percent' => $percent];
            }
        }

        // Le chemin n'est jamais exposé (écran Supervision) : seul le libellé déclaré l'est.
        ['label' => $label, 'free' => $free, 'total' => $total, 'percent' => $percent] = $worst;
        $details = ['free_bytes' => (int) $free, 'total_bytes' => (int) $total, 'free_percent' => $percent]
            + ($label === null ? [] : ['volume' => $label]);
        $summary = sprintf(
            '%s libres sur %s (%s %%)%s.',
            $this->human($free),
            $this->human($total),
            number_format($percent, 1, ',', ' '),
            $label === null ? '' : " — {$label}",
        );

        return match (true) {
            $percent < self::CRITICAL_PERCENT => CheckResult::critical('Disque presque plein : '.$summary, $details),
            $percent < self::WARNING_PERCENT => CheckResult::warning('Espace faible : '.$summary, $details),
            default => CheckResult::ok($summary, $details),
        };
    }

    /**
     * Espace [libre, total] en octets, ou null si le volume est illisible.
     *
     * @return array{0: float, 1: float}|null
     */
    protected function space(string $path): ?array
    {
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);

        return $free === false || $total === false || $total <= 0 ? null : [$free, $total];
    }

    private function human(float $bytes): string
    {
        $units = ['o', 'Ko', 'Mo', 'Go', 'To'];
        $power = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;

        return number_format($bytes / 1024 ** $power, 1, ',', ' ').' '.$units[$power];
    }
}
