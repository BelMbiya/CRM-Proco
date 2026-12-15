<?php

namespace App\Services\System\Health\Checks;

use App\Console\Commands\FlushMetrics;
use App\Services\System\Health\CheckResult;
use App\Services\System\Health\HealthCheck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Planificateur : crm:metrics:flush tourne chaque minute et laisse un battement. Sans lui :
 * ni escalade SLA, ni purge des exports, ni sauvegarde.
 */
class SchedulerCheck implements HealthCheck
{
    private const LATE_SECONDS = 150;

    private const DOWN_SECONDS = 600;

    public function key(): string
    {
        return 'scheduler';
    }

    public function label(): string
    {
        return 'Planificateur';
    }

    public function run(): CheckResult
    {
        $heartbeat = Cache::get(FlushMetrics::HEARTBEAT_KEY);

        if (! is_string($heartbeat)) {
            return CheckResult::critical('Aucun battement : le planificateur ne tourne pas (schedule:work ou cron).', ['last_heartbeat' => null]);
        }

        $age = (int) Carbon::parse($heartbeat)->diffInSeconds(now(), true);
        $details = ['last_heartbeat' => $heartbeat, 'age_seconds' => $age];

        return match (true) {
            $age > self::DOWN_SECONDS => CheckResult::critical('Arrêté depuis '.QueueCheck::duration($age).' : ni escalade SLA, ni purge, ni sauvegarde.', $details),
            $age > self::LATE_SECONDS => CheckResult::warning("En retard (dernier passage il y a {$age} s).", $details),
            default => CheckResult::ok("Actif (dernier passage il y a {$age} s).", $details),
        };
    }
}
