<?php

/*
 * US-4.3 — Écran « Supervision » : état de santé du système et métriques, réservés au super-admin.
 */

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role;
use App\Models\BackupRun;
use App\Models\User;
use App\Services\System\Health\CheckResult;
use App\Services\System\Health\Checks\DiskCheck;
use App\Services\System\Metrics\MetricsRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

function healthLogin(string $role = 'super-admin'): User
{
    $user = userWithRole($role);
    // Rôles à privilèges : la 2FA est obligatoire avant tout accès (sinon 403 d'enrôlement).
    enableTwoFactor($user);
    test()->actingAs($user);

    return $user;
}

/** @return array<string, array<string, mixed>> */
function checksByKey(TestResponse $response): array
{
    return collect($response->json('data.checks'))->keyBy('key')->all();
}

describe('accès', function () {
    it('est réservé au super-administrateur par défaut', function () {
        expect(PermissionEnum::SystemMonitor->value)->toBe('system.monitor')
            ->and(Role::SuperAdmin->defaultPermissions())->toContain(PermissionEnum::SystemMonitor)
            ->and(Role::Admin->defaultPermissions())->not->toContain(PermissionEnum::SystemMonitor)
            ->and(Role::Supervisor->defaultPermissions())->not->toContain(PermissionEnum::SystemMonitor);
    });

    it('🛡️ refuse l\'accès à tout autre rôle', function (string $role) {
        healthLogin($role);

        $this->getJson('/v1/system/health')->assertForbidden();
    })->with(['admin', 'supervisor', 'quality', 'agent']);

    it('🛡️ refuse un invité', function () {
        $this->getJson('/v1/system/health')->assertUnauthorized();
    });

    it('🛡️ n\'accepte que les plages prévues', function (string $range) {
        healthLogin();

        $this->getJson('/v1/system/health?range='.urlencode($range))->assertUnprocessable();
    })->with(['30d', '1 OR 1=1', '']);
});

describe('état de santé', function () {
    beforeEach(function () {
        Cache::flush();
        healthLogin();
    });

    it('renvoie un état global et un contrôle par composant, avec libellé et résumé', function () {
        $response = $this->getJson('/v1/system/health')->assertOk();

        expect($response->json('data.status'))->toBeIn(['ok', 'warning', 'critical'])
            ->and(array_keys(checksByKey($response)))->toEqualCanonicalizing(['database', 'queues', 'scheduler', 'backups', 'disk', 'realtime'])
            ->and($response->json('data.checks.0'))->toHaveKeys(['key', 'label', 'status', 'summary'])
            ->and($response->json('data.environment'))->toHaveKeys(['app_version', 'php_version', 'environment']);
    });

    it('base de données : joignable, avec sa latence', function () {
        $database = checksByKey($this->getJson('/v1/system/health'))['database'];

        expect($database['status'])->toBe('ok')->and($database['details']['latency_ms'])->toBeNumeric();
    });

    it('files : en alerte quand un job attend depuis plus de 5 minutes (aucun worker)', function () {
        config(['queue.default' => 'database']);
        DB::table('jobs')->insert([
            'queue' => 'long', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
            'available_at' => now()->subMinutes(12)->getTimestamp(), 'created_at' => now()->subMinutes(12)->getTimestamp(),
        ]);

        $queues = checksByKey($this->getJson('/v1/system/health'))['queues'];

        expect($queues['status'])->toBe('critical')
            ->and($queues['summary'])->toContain('worker')
            ->and($queues['details']['depth']['long'])->toBe(1)
            ->and($queues['details']['oldest_pending_seconds'])->toBeGreaterThanOrEqual(700);
    });

    it('files : signale les jobs échoués des dernières 24 h', function () {
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $queues = checksByKey($this->getJson('/v1/system/health'))['queues'];

        expect($queues['status'])->toBe('warning')->and($queues['details']['failed_last_24h'])->toBe(1);
    });

    it('planificateur : critique sans battement récent, correct après crm:metrics:flush', function () {
        expect(checksByKey($this->getJson('/v1/system/health'))['scheduler']['status'])->toBe('critical');

        $this->artisan('crm:metrics:flush')->assertSuccessful();
        Cache::forget('crm:system-health');

        expect(checksByKey($this->getJson('/v1/system/health'))['scheduler']['status'])->toBe('ok');
    });

    it('sauvegardes : critique sans sauvegarde récente, correcte avec une sauvegarde et un essai de restauration réussis', function () {
        expect(checksByKey($this->getJson('/v1/system/health'))['backups']['status'])->toBe('critical');

        BackupRun::record(BackupRun::KIND_BACKUP, BackupRun::SUCCEEDED, disk: 'backups', path: 'CRM/a.zip', sizeBytes: 1000);
        BackupRun::record(BackupRun::KIND_VERIFY, BackupRun::SUCCEEDED, disk: 'backups', path: 'CRM/a.zip');
        config(['backup.backup.password' => str_repeat('x', 30), 'backup.backup.destination.disks' => ['backups', 'backups_s3']]);
        Cache::forget('crm:system-health');

        $backups = checksByKey($this->getJson('/v1/system/health'))['backups'];
        expect($backups['status'])->toBe('ok')
            ->and($backups['details']['last_backup']['size_bytes'])->toBe(1000)
            ->and($backups['details']['last_verify']['status'])->toBe('succeeded');
    });

    it('sauvegardes : en alerte si la dernière restauration d\'essai a échoué', function () {
        BackupRun::record(BackupRun::KIND_BACKUP, BackupRun::SUCCEEDED, disk: 'backups');
        BackupRun::record(BackupRun::KIND_VERIFY, BackupRun::FAILED, disk: 'backups', error: 'pg_restore a échoué');
        config(['backup.backup.password' => str_repeat('x', 30), 'backup.backup.destination.disks' => ['backups', 'backups_s3']]);

        expect(checksByKey($this->getJson('/v1/system/health'))['backups']['status'])->toBe('warning');
    });

    it('🛡️ ne divulgue ni secret ni chemin du serveur', function () {
        config(['backup.backup.password' => 'mot-de-passe-archive-tres-secret', 'database.connections.pgsql.password' => 'db-secret-xyz']);

        $body = $this->getJson('/v1/system/health')->assertOk()->getContent();

        expect($body)->not->toContain('mot-de-passe-archive-tres-secret')->not->toContain('db-secret-xyz')
            ->not->toContain(str_replace('\\', '\\\\', base_path()))->not->toContain(base_path());
    });

    it('un contrôle en panne n\'empêche pas les autres de répondre', function () {
        config(['filesystems.disks.backups.root' => null]);
        app()->bind(DiskCheck::class, fn () => new class extends DiskCheck
        {
            public function run(): CheckResult
            {
                throw new RuntimeException('panne simulée');
            }
        });

        $checks = checksByKey($this->getJson('/v1/system/health')->assertOk());

        expect($checks['disk']['status'])->toBe('critical')
            ->and($checks['disk']['summary'])->toBe('Contrôle impossible.')
            ->and($checks['database']['status'])->toBe('ok');
    });
});

describe('métriques', function () {
    beforeEach(function () {
        Cache::flush();
    });

    it('compte les requêtes, les erreurs et la latence de chaque minute', function () {
        Route::middleware('api')->get('v1/_metrics-probe/ok', fn () => ['ok' => true]);
        Route::middleware('api')->get('v1/_metrics-probe/boom', fn () => throw new RuntimeException('x'));

        $this->getJson('/v1/_metrics-probe/ok');
        $this->getJson('/v1/_metrics-probe/ok');
        $this->getJson('/v1/_metrics-probe/boom');
        $this->getJson('/v1/route-inconnue');
        $this->getJson('/up');

        $sample = app(MetricsRecorder::class)->sample(now());

        expect($sample->requests)->toBe(4)
            ->and($sample->errors5xx)->toBe(1)
            ->and($sample->errors4xx)->toBe(1)
            ->and(array_sum($sample->latencyBuckets))->toBe(4);
    });

    it('⚡ 50 incréments simultanés donnent un total exact', function () {
        $recorder = app(MetricsRecorder::class);

        foreach (range(1, 50) as $i) {
            $recorder->recordRequest(200, 12.0);
        }

        expect($recorder->sample(now())->requests)->toBe(50);
    });

    it('⚡ l\'agrégation par minute est idempotente (jamais comptée deux fois)', function () {
        Carbon::setTestNow('2026-12-13 10:00:30');
        $recorder = app(MetricsRecorder::class);
        foreach (range(1, 3) as $i) {
            $recorder->recordRequest(200, 80.0);
        }

        Carbon::setTestNow('2026-12-13 10:01:10');
        $this->artisan('crm:metrics:flush')->assertSuccessful();
        $this->artisan('crm:metrics:flush')->assertSuccessful();

        $row = DB::table('system_metric_points')->where('minute', '2026-12-13 10:00:00+00')->sole();
        expect($row->requests)->toBe(3)
            ->and(DB::table('system_metric_points')->where('minute', '2026-12-13 10:00:00+00')->count())->toBe(1);

        Carbon::setTestNow();
    });

    it('purge les points de plus de 30 jours', function () {
        DB::table('system_metric_points')->insert(['minute' => now()->subDays(31)->startOfMinute(), 'requests' => 1, 'errors_4xx' => 0, 'errors_5xx' => 0, 'latency_buckets' => '{1,0,0,0,0,0,0,0}', 'queue_depth' => 0]);

        $this->artisan('crm:metrics:flush')->assertSuccessful();

        expect(DB::table('system_metric_points')->where('minute', '<', now()->subDays(30))->count())->toBe(0);
    });

    it('expose les séries 24 h (pas de 5 min) avec latence p50/p95', function () {
        healthLogin();
        DB::table('system_metric_points')->insert([
            ['minute' => now()->subMinutes(20)->startOfMinute(), 'requests' => 10, 'errors_4xx' => 1, 'errors_5xx' => 2, 'latency_buckets' => '{0,5,5,0,0,0,0,0}', 'queue_depth' => 3],
            ['minute' => now()->subMinutes(19)->startOfMinute(), 'requests' => 10, 'errors_4xx' => 0, 'errors_5xx' => 0, 'latency_buckets' => '{0,0,10,0,0,0,0,0}', 'queue_depth' => 1],
        ]);

        $series = $this->getJson('/v1/system/health?range=24h')->assertOk()->json('data.series');

        expect($series['range'])->toBe('24h')
            ->and($series['step_seconds'])->toBe(300)
            ->and(collect($series['points'])->sum('requests'))->toBe(20)
            ->and(collect($series['points'])->sum('errors_5xx'))->toBe(2)
            ->and(collect($series['points'])->max('p95_ms'))->toBeGreaterThan(100)->toBeLessThanOrEqual(250);
    });
});
