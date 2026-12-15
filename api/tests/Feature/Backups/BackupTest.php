<?php

/*
 * US-4.5 — Sauvegardes chiffrées hors site, testées par restauration.
 */

use App\Listeners\Backups\RecordBackupRun;
use App\Models\BackupRun;
use App\Services\Backups\BackupVerifier;
use App\Services\Backups\UnsafeRestoreTarget;
use App\Support\ProductionReadiness;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;

const STRONG_ARCHIVE_PASSWORD = 'archive-de-test-tres-longue-0123456789';

function backupName(): string
{
    return (string) config('backup.backup.name');
}

describe('configuration', function () {
    it('⚡ sauvegarde et restauration d\'essai passent par PostgreSQL directement, jamais par PgBouncer', function () {
        $direct = config('database.connections.pgsql_direct');
        $app = config('database.connections.pgsql');

        // Sans pooler : même base, même serveur, mêmes garde-fous que l'application.
        expect($direct['database'])->toBe($app['database'])
            ->and($direct['host'])->toBe($app['host'])
            ->and((string) $direct['port'])->toBe((string) $app['port'])
            ->and($direct['server_options'])->toBe($app['server_options'])
            ->and(BackupVerifier::SOURCE)->toBe('pgsql_direct');
    });

    it('sauvegarde la base au format pg_dump custom et les seuls fichiers durables', function () {
        $include = config('backup.backup.source.files.include');
        $exclude = config('backup.backup.source.files.exclude');

        expect(config('backup.backup.source.databases'))->toBe(['pgsql_direct'])
            ->and(config('database.connections.pgsql_direct.dump.add_extra_option'))->toBe('--format=custom')
            ->and($include)->toContain(storage_path('app/private/attachments'))->toContain(public_path('images/branding'))
            ->and($include)->not->toContain(base_path())
            // Exports et listes importées : fichiers temporaires de données personnelles, jamais archivés.
            ->and(collect($include)->filter(fn (string $path) => str_contains($path, 'exports') || str_contains($path, 'contact-imports')))->toBeEmpty()
            ->and($exclude)->toBeArray();
    });

    it('chiffre les archives (AES-256) avec le mot de passe de l\'environnement', function () {
        expect(config('backup.backup.encryption'))->toBe('default')
            ->and(array_key_exists('password', config('backup.backup')))->toBeTrue();
    });

    it('applique la rétention : 7 quotidiennes, 4 hebdomadaires, 6 mensuelles', function () {
        expect(config('backup.cleanup.default_strategy'))->toMatchArray([
            'keep_all_backups_for_days' => 7,
            'keep_daily_backups_for_days' => 7,
            'keep_weekly_backups_for_weeks' => 4,
            'keep_monthly_backups_for_months' => 6,
        ]);
    });

    it('n\'envoie un e-mail qu\'en cas de problème (pas de bruit en cas de succès)', function () {
        $channels = collect(config('backup.notifications.notifications'))->mapWithKeys(fn ($channels, $class) => [class_basename($class) => $channels]);

        expect($channels['BackupHasFailedNotification'])->toBe(['mail'])
            ->and($channels['UnhealthyBackupWasFoundNotification'])->toBe(['mail'])
            ->and($channels['CleanupHasFailedNotification'])->toBe(['mail'])
            ->and($channels['BackupWasSuccessfulNotification'])->toBe([])
            ->and($channels['HealthyBackupWasFoundNotification'])->toBe([]);
    });

    it('prévient les super-administrateurs actifs', function () {
        $admin = userWithRole('super-admin');
        userWithRole('super-admin', ['is_active' => false]);
        userWithRole('admin');

        $notifiable = app(config('backup.notifications.notifiable'));

        expect($notifiable->routeNotificationForMail())->toBe([$admin->email]);
    });

    it('est planifiée : sauvegarde, nettoyage, surveillance quotidiens ; restauration d\'essai hebdomadaire', function () {
        $events = collect(app(Schedule::class)->events())->mapWithKeys(fn ($e) => [trim(str_replace(["'", '"'], '', strstr((string) $e->command, 'artisan') ?: '')) => $e]);

        expect($events)->toHaveKeys(['artisan crm:backup', 'artisan backup:clean', 'artisan backup:monitor', 'artisan crm:backup:verify'])
            ->and($events['artisan crm:backup']->withoutOverlapping)->toBeTrue()
            ->and($events['artisan crm:backup:verify']->expression)->toEndWith('0');
    });
});

describe('crm:backup', function () {
    it('🛡️ refuse de produire une archive non chiffrée ou faiblement chiffrée', function (?string $password) {
        config(['backup.backup.password' => $password]);

        $this->artisan('crm:backup')->assertFailed();

        $run = BackupRun::query()->sole();
        expect($run->kind)->toBe(BackupRun::KIND_BACKUP)
            ->and($run->status)->toBe(BackupRun::FAILED)
            ->and($run->error)->toContain('BACKUP_ARCHIVE_PASSWORD');
    })->with(['absent' => null, 'vide' => '', 'trop court' => 'court123']);
});

describe('historique', function () {
    it('enregistre chaque sauvegarde réussie par destination, avec sa taille', function () {
        Storage::fake('backups');
        Storage::disk('backups')->put(backupName().'/2026-12-13-01-30-00.zip', str_repeat('x', 2048));

        app(RecordBackupRun::class)->handleSuccess(new BackupWasSuccessful('backups', backupName()));

        $run = BackupRun::query()->sole();
        expect($run->status)->toBe(BackupRun::SUCCEEDED)
            ->and($run->disk)->toBe('backups')
            ->and($run->path)->toBe(backupName().'/2026-12-13-01-30-00.zip')
            ->and($run->size_bytes)->toBe(2048);
    });

    it('enregistre un échec avec un message borné', function () {
        app(RecordBackupRun::class)->handleFailure(new BackupHasFailed(new Exception(str_repeat('é', 2000)), 'backups', backupName()));

        $run = BackupRun::query()->sole();
        expect($run->status)->toBe(BackupRun::FAILED)
            ->and(mb_strlen((string) $run->error))->toBeLessThanOrEqual(500);
    });

    it('🛡️ est en ajout seul : ni modification ni suppression, même en SQL brut', function () {
        $run = BackupRun::record(BackupRun::KIND_BACKUP, BackupRun::SUCCEEDED, disk: 'backups');

        expect(fn () => DB::table('backup_runs')->where('id', $run->id)->update(['status' => 'failed']))->toThrow(QueryException::class);
        expect(fn () => DB::table('backup_runs')->where('id', $run->id)->delete())->toThrow(QueryException::class);
    });
});

describe('restauration d\'essai', function () {
    it('🛡️ refuse toute base cible qui n\'est pas une base jetable dédiée', function (string $target) {
        expect(fn () => app(BackupVerifier::class)->guardTarget($target))->toThrow(UnsafeRestoreTarget::class);
    })->with([
        'base de l\'application' => fn () => (string) config('database.connections.pgsql.database'),
        'base système' => 'postgres',
        'sans préfixe' => 'crm_copie',
        'injection SQL' => 'crm_restore_check_x"; DROP DATABASE crm; --',
    ]);

    it('accepte une base jetable correctement nommée', function () {
        app(BackupVerifier::class)->guardTarget('crm_restore_check_01jf8z6q4m3t7v2w9x5y1a0bcd');

        expect(true)->toBeTrue();
    });

    it('restaure la dernière sauvegarde dans une base jetable, contrôle, puis la supprime', function () {
        $binaries = (string) env('DB_DUMP_BINARY_PATH', '');
        if (! is_file(rtrim($binaries, '/\\').DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'pg_restore.exe' : 'pg_restore'))) {
            $this->markTestSkipped('pg_dump/pg_restore introuvables (DB_DUMP_BINARY_PATH).');
        }
        if (blank(config('crm.backup.verify_username'))) {
            $this->markTestSkipped('Rôle PostgreSQL de vérification non configuré (BACKUP_VERIFY_DB_USERNAME, droit CREATEDB).');
        }

        $root = storage_path('framework/testing/backups-'.uniqid());
        config([
            'filesystems.disks.backups' => ['driver' => 'local', 'root' => $root],
            'backup.backup.password' => STRONG_ARCHIVE_PASSWORD,
            'backup.backup.destination.disks' => ['backups'],
            'backup.backup.source.files.include' => [public_path('images')],
        ]);

        // La base de test est dans une transaction : on sauvegarde son schéma (et les données validées).
        expect(Artisan::call('crm:backup'))->toBe(0);
        expect(Artisan::call('crm:backup:verify', ['--disk' => 'backups']))->toBe(0);

        $verify = BackupRun::query()->where('kind', BackupRun::KIND_VERIFY)->sole();
        expect($verify->status)->toBe(BackupRun::SUCCEEDED)
            ->and($verify->details['tables'])->toBeGreaterThan(10)
            ->and(DB::select("select 1 from pg_database where datname like 'crm_restore_check_%'"))->toBe([]);

        File::deleteDirectory($root);
    });
});

describe('contrôle de production', function () {
    it('signale une sauvegarde mal configurée', function (array $override, string $expected) {
        config([
            'backup.backup.password' => STRONG_ARCHIVE_PASSWORD,
            'backup.backup.destination.disks' => ['backups', 'backups_s3'],
            ...$override,
        ]);

        expect(implode("\n", app(ProductionReadiness::class)->warnings()))->toContain($expected);
    })->with([
        'mot de passe absent' => [['backup.backup.password' => null], 'BACKUP_ARCHIVE_PASSWORD'],
        'aucune copie hors site' => [['backup.backup.destination.disks' => ['backups']], 'hors site'],
    ]);

    it('ne signale rien pour une sauvegarde chiffrée et copiée hors site', function () {
        config(['backup.backup.password' => STRONG_ARCHIVE_PASSWORD, 'backup.backup.destination.disks' => ['backups', 'backups_s3']]);

        expect(implode("\n", app(ProductionReadiness::class)->warnings()))->not->toContain('BACKUP')->not->toContain('hors site');
    });
});
