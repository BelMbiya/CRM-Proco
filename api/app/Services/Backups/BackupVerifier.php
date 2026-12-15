<?php

namespace App\Services\Backups;

use App\Models\BackupRun;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\BackupDestination\BackupDestination;
use Throwable;
use ZipArchive;

/**
 * Restauration d'essai (US-4.5) — Template Method : récupérer → déchiffrer → restaurer → contrôler,
 * le nettoyage (base jetable supprimée, fichiers temporaires effacés) étant garanti en `finally`.
 *
 * Une sauvegarde jamais restaurée n'est pas une sauvegarde : ce contrôle prouve chaque semaine que
 * l'archive se déchiffre, que le dump se restaure sans erreur et que le schéma est complet.
 */
class BackupVerifier
{
    /** Accès direct à PostgreSQL, même derrière PgBouncer (config/database.php). */
    public const SOURCE = 'pgsql_direct';

    public const TARGET_PREFIX = 'crm_restore_check_';

    /** Tables sans lesquelles le CRM ne redémarre pas. */
    private const CRITICAL_TABLES = ['users', 'roles', 'tickets', 'customers', 'audit_logs', 'settings', 'migrations'];

    private const MAINTENANCE = 'backup_maintenance';

    private const RESTORED = 'backup_restored';

    public function verify(string $disk): BackupRun
    {
        $started = hrtime(true);
        $target = self::TARGET_PREFIX.strtolower((string) Str::ulid());
        $workdir = storage_path('app/backup-temp/verify-'.Str::lower((string) Str::ulid()));
        $backup = null;

        try {
            $this->guardTarget($target);
            $backup = $this->newestBackup($disk);
            $dump = $this->extractDatabaseDump($backup, $workdir);
            $this->createDatabase($target);
            $this->restore($dump, $target);
            $details = $this->inspect($target);

            return BackupRun::record(
                BackupRun::KIND_VERIFY,
                BackupRun::SUCCEEDED,
                disk: $disk,
                path: $backup->path(),
                sizeBytes: (int) $backup->sizeInBytes(),
                durationMs: $this->elapsed($started),
                details: $details + ['backup_date' => $backup->date()->toIso8601String()],
            );
        } catch (Throwable $e) {
            return BackupRun::record(
                BackupRun::KIND_VERIFY,
                BackupRun::FAILED,
                disk: $disk,
                path: $backup?->path(),
                durationMs: $this->elapsed($started),
                error: $e->getMessage(),
            );
        } finally {
            $this->cleanup($target, $workdir);
        }
    }

    /**
     * Le nom est fixé par ce service (préfixe + ULID), mais la garde est publique et testée :
     * jamais la base de l'application, jamais une base système, jamais un nom hors motif.
     */
    public function guardTarget(string $name): void
    {
        $application = (string) config('database.connections.'.self::SOURCE.'.database');

        if ($name === $application || preg_match('/\A'.self::TARGET_PREFIX.'[0-9a-z]{26}\z/', $name) !== 1) {
            throw UnsafeRestoreTarget::named($name);
        }
    }

    private function newestBackup(string $disk): Backup
    {
        $backup = BackupDestination::create($disk, (string) config('backup.backup.name'))->newestBackup();

        if ($backup === null) {
            throw new RuntimeException("Aucune sauvegarde trouvée sur la destination « {$disk} ».");
        }

        return $backup;
    }

    private function extractDatabaseDump(Backup $backup, string $workdir): string
    {
        File::ensureDirectoryExists($workdir);
        $archive = $workdir.DIRECTORY_SEPARATOR.'archive.zip';

        $stream = $backup->stream();
        $target = fopen($archive, 'wb');
        if (! is_resource($stream) || $target === false) {
            throw new RuntimeException('Archive illisible sur la destination.');
        }
        stream_copy_to_stream($stream, $target);
        fclose($target);

        $zip = new ZipArchive;
        if ($zip->open($archive) !== true) {
            throw new RuntimeException('Archive corrompue : ouverture impossible.');
        }

        try {
            $entry = null;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);
                // Archive créée sous Windows : séparateurs « \ ».
                $normalized = str_replace('\\', '/', $name);
                if (str_starts_with($normalized, 'db-dumps/') && str_ends_with($normalized, '.dump')) {
                    $entry = $name;
                    break;
                }
            }

            if ($entry === null) {
                throw new RuntimeException('Archive sans dump de base de données.');
            }

            $zip->setPassword((string) config('backup.backup.password'));
            $contents = $zip->getFromName($entry);
            if ($contents === false || $contents === '') {
                throw new RuntimeException('Déchiffrement impossible : mot de passe d\'archive erroné ou archive altérée.');
            }
        } finally {
            $zip->close();
        }

        $dump = $workdir.DIRECTORY_SEPARATOR.'database.dump';
        File::put($dump, $contents);

        return $dump;
    }

    private function createDatabase(string $target): void
    {
        $this->guardTarget($target);
        // Connexion dédiée hors transaction : CREATE DATABASE est interdit dans une transaction.
        $this->connection(self::MAINTENANCE, (string) config('database.connections.'.self::SOURCE.'.database'))
            ->statement('CREATE DATABASE "'.$target.'"');
    }

    private function restore(string $dump, string $target): void
    {
        $config = $this->verifierConfig();
        $binary = rtrim((string) ($config['dump']['dump_binary_path'] ?? ''), '/\\');
        $binary = ($binary === '' ? '' : $binary.DIRECTORY_SEPARATOR).'pg_restore';

        $result = Process::timeout((int) ($config['dump']['timeout'] ?? 3600))
            // Mot de passe par variable d'environnement : jamais visible dans la liste des processus.
            ->env(['PGPASSWORD' => (string) ($config['password'] ?? '')])
            ->run([
                $binary, '--no-owner', '--no-privileges', '--exit-on-error',
                '--host', (string) ($config['host'] ?? '127.0.0.1'),
                '--port', (string) ($config['port'] ?? '5432'),
                '--username', (string) ($config['username'] ?? ''),
                '--dbname', $target,
                $dump,
            ]);

        if ($result->failed()) {
            throw new RuntimeException('pg_restore a échoué : '.mb_substr(trim($result->errorOutput()), 0, 300));
        }
    }

    /**
     * @return array{tables: int, migrations: int, users: int}
     */
    private function inspect(string $target): array
    {
        $restored = $this->connection(self::RESTORED, $target);

        $tables = collect($restored->select("select table_name from information_schema.tables where table_schema = 'public' and table_type = 'BASE TABLE'"))
            ->pluck('table_name')->all();
        $missing = array_values(array_diff(self::CRITICAL_TABLES, $tables));

        if ($missing !== []) {
            throw new RuntimeException('Schéma restauré incomplet : '.implode(', ', $missing).' manquante(s).');
        }

        $migrations = (int) $restored->table('migrations')->count();
        $expected = (int) DB::connection(self::SOURCE)->table('migrations')->count();

        if ($migrations < $expected) {
            throw new RuntimeException("Schéma restauré en retard : {$migrations} migration(s) sur {$expected}.");
        }

        return ['tables' => count($tables), 'migrations' => $migrations, 'users' => (int) $restored->table('users')->count()];
    }

    private function cleanup(string $target, string $workdir): void
    {
        DB::purge(self::RESTORED);

        try {
            $this->guardTarget($target);
            $this->connection(self::MAINTENANCE, (string) config('database.connections.'.self::SOURCE.'.database'))
                ->statement('DROP DATABASE IF EXISTS "'.$target.'" WITH (FORCE)');
        } catch (Throwable) {
            // Base jamais créée : rien à supprimer.
        } finally {
            DB::purge(self::MAINTENANCE);
            File::deleteDirectory($workdir);
        }
    }

    private function connection(string $name, string $database): Connection
    {
        config(["database.connections.{$name}" => [...$this->verifierConfig(), 'database' => $database]]);
        DB::purge($name);

        return DB::connection($name);
    }

    /**
     * Connexion directe à PostgreSQL (jamais PgBouncer : CREATE DATABASE, pg_restore), avec les identifiants du rôle dédié à la vérification s'ils sont fournis.
     *
     * @return array<string, mixed>
     */
    private function verifierConfig(): array
    {
        $config = (array) config('database.connections.'.self::SOURCE);
        $username = config('crm.backup.verify_username');

        if (is_string($username) && $username !== '') {
            $config['username'] = $username;
            $config['password'] = (string) config('crm.backup.verify_password');
        }

        return $config;
    }

    private function elapsed(int|float $started): int
    {
        return (int) round((hrtime(true) - $started) / 1e6);
    }
}
