<?php

namespace App\Services\System\Health;

use App\Services\System\Health\Checks\BackupCheck;
use App\Services\System\Health\Checks\DatabaseCheck;
use App\Services\System\Health\Checks\DiskCheck;
use App\Services\System\Health\Checks\QueueCheck;
use App\Services\System\Health\Checks\RealtimeCheck;
use App\Services\System\Health\Checks\SchedulerCheck;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Agrège les contrôles de santé. Un contrôle qui lève une exception est rapporté en « critique »
 * sans empêcher les autres de répondre (l'écran reste utile précisément quand ça va mal).
 */
class SystemHealth
{
    /** @var list<class-string<HealthCheck>> */
    private const CHECKS = [
        DatabaseCheck::class,
        QueueCheck::class,
        SchedulerCheck::class,
        BackupCheck::class,
        DiskCheck::class,
        RealtimeCheck::class,
    ];

    public function __construct(private readonly Container $container) {}

    /**
     * @return array{status: string, checked_at: string, checks: list<array{key: string, label: string, status: string, summary: string, details: array<string, mixed>}>}
     */
    public function report(): array
    {
        $checks = [];
        $worst = CheckResult::OK;

        foreach (self::CHECKS as $class) {
            /** @var HealthCheck $check */
            $check = $this->container->make($class);

            try {
                $result = $check->run();
            } catch (Throwable $e) {
                Log::error('system.health_check_failed', ['check' => $check->key(), 'exception_class' => $e::class]);
                $result = CheckResult::critical('Contrôle impossible.');
            }

            if (CheckResult::SEVERITY[$result->status] > CheckResult::SEVERITY[$worst]) {
                $worst = $result->status;
            }

            $checks[] = [
                'key' => $check->key(),
                'label' => $check->label(),
                'status' => $result->status,
                'summary' => $result->summary,
                'details' => $result->details,
            ];
        }

        return ['status' => $worst, 'checked_at' => now()->toIso8601String(), 'checks' => $checks];
    }
}
