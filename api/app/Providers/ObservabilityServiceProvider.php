<?php

namespace App\Providers;

use App\Listeners\Backups\RecordBackupRun;
use App\Services\System\Metrics\DatabaseMetricsRecorder;
use App\Services\System\Metrics\MetricsRecorder;
use App\Services\System\Metrics\RedisMetricsRecorder;
use App\Support\Observability\RequestId;
use App\Support\Observability\RequestStats;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;

/**
 * Observabilité (US-4.1) : compteur SQL par requête, requêtes SQL lentes, cycle de vie des jobs,
 * historique des sauvegardes (US-4.5).
 * Observer : on écoute les événements du framework, sans toucher au code métier.
 */
class ObservabilityServiceProvider extends ServiceProvider
{
    /**
     * Début des jobs en cours (hrtime), par identifiant de job : un worker n'en traite qu'un à la fois.
     *
     * @var array<string, int|float>
     */
    private array $jobStartedAt = [];

    public function register(): void
    {
        $this->app->scoped(RequestStats::class);
        // Métriques HTTP (US-4.3) : un seul aller-retour par requête, après l'envoi de la réponse.
        // Redis (production) : pipeline HINCRBY ; sinon une instruction SQL atomique (repli).
        $this->app->singleton(MetricsRecorder::class, fn ($app) => config('cache.default') === 'redis'
            ? new RedisMetricsRecorder($app->make('redis'), (string) config('cache.stores.redis.connection', 'cache'))
            : new DatabaseMetricsRecorder($app->make('db')->connection()));
    }

    public function boot(): void
    {
        DB::listen(function (QueryExecuted $query): void {
            $this->app->make(RequestStats::class)->queries++;

            // Durée inconnue (null) : la requête n'est pas comptée comme lente.
            $time = $query->time ?? 0.0;

            if ($time >= (int) config('crm.logging.slow_query_ms') && $query->time !== null) {
                // SQL avec ses marqueurs « ? » : jamais les valeurs liées (données personnelles, secrets).
                Log::warning('db.slow_query', [
                    'request_id' => Context::get(RequestId::CONTEXT_KEY),
                    'connection' => $query->connectionName,
                    'sql' => $query->sql,
                    'duration_ms' => round($time, 2),
                ]);
            }
        });

        Event::listen(BackupWasSuccessful::class, [RecordBackupRun::class, 'handleSuccess']);
        Event::listen(BackupHasFailed::class, [RecordBackupRun::class, 'handleFailure']);

        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->jobStartedAt[$this->jobKey($event->job->getJobId(), $event->job->getName())] = hrtime(true);
        });

        Event::listen(JobProcessed::class, function (JobProcessed $event): void {
            Log::info('queue.job.processed', [...$this->jobContext($event->job), 'duration_ms' => $this->jobDuration($event->job)]);
        });

        Event::listen(JobFailed::class, function (JobFailed $event): void {
            Log::error('queue.job.failed', [
                ...$this->jobContext($event->job),
                'duration_ms' => $this->jobDuration($event->job),
                'exception_class' => $event->exception::class,
                'exception' => mb_substr($event->exception->getMessage(), 0, 500),
            ]);
        });
    }

    /** @return array<string, mixed> */
    private function jobContext(Job $job): array
    {
        return [
            // Hydraté depuis la charge utile du job : l'identifiant de la requête qui l'a lancé.
            'request_id' => Context::get(RequestId::CONTEXT_KEY),
            'job' => $job->resolveName(),
            'queue' => $job->getQueue(),
            'connection' => $job->getConnectionName(),
            'attempts' => $job->attempts(),
        ];
    }

    private function jobDuration(Job $job): float
    {
        $key = $this->jobKey($job->getJobId(), $job->getName());
        $started = $this->jobStartedAt[$key] ?? null;
        unset($this->jobStartedAt[$key]);

        return $started === null ? 0.0 : round((hrtime(true) - $started) / 1e6, 2);
    }

    private function jobKey(string|int|null $id, string $name): string
    {
        return ($id ?? 'sync').'|'.$name;
    }
}
