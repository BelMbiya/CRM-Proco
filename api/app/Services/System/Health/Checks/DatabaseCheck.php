<?php

namespace App\Services\System\Health\Checks;

use App\Services\System\Health\CheckResult;
use App\Services\System\Health\HealthCheck;
use Illuminate\Support\Facades\DB;
use Throwable;

class DatabaseCheck implements HealthCheck
{
    private const SLOW_MS = 250;

    public function key(): string
    {
        return 'database';
    }

    public function label(): string
    {
        return 'Base de données';
    }

    public function run(): CheckResult
    {
        $started = hrtime(true);

        try {
            DB::select('select 1');
        } catch (Throwable) {
            return CheckResult::critical('Base de données injoignable.');
        }

        $latency = round((hrtime(true) - $started) / 1e6, 1);
        $details = ['latency_ms' => $latency];

        return $latency > self::SLOW_MS
            ? CheckResult::warning("Réponse lente ({$latency} ms).", $details)
            : CheckResult::ok("Joignable ({$latency} ms).", $details);
    }
}
