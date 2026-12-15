<?php

namespace App\Console\Commands;

use App\Models\BackupRun;
use App\Services\Backups\BackupVerifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Restauration d'essai hebdomadaire de la dernière sauvegarde (US-4.5).
 */
class VerifyBackup extends Command
{
    protected $signature = 'crm:backup:verify {--disk= : Destination à contrôler (par défaut : la première configurée)}';

    protected $description = 'Restaure la dernière sauvegarde dans une base jetable, la contrôle, puis la supprime';

    public function handle(BackupVerifier $verifier): int
    {
        /** @var list<string> $disks */
        $disks = (array) config('backup.backup.destination.disks', []);
        $disk = (string) ($this->option('disk') ?: ($disks[0] ?? ''));

        if ($disk === '' || ! in_array($disk, $disks, true) && $this->option('disk') === null) {
            $this->components->error('Aucune destination de sauvegarde configurée (BACKUP_DISKS).');

            return self::FAILURE;
        }

        $run = $verifier->verify($disk);

        if ($run->status === BackupRun::FAILED) {
            Log::error('backup.verify_failed', ['disk' => $disk, 'path' => $run->path, 'error' => $run->error]);
            $this->components->error('Restauration d\'essai échouée : '.$run->error);

            return self::FAILURE;
        }

        Log::info('backup.verified', ['disk' => $disk, 'path' => $run->path, 'duration_ms' => $run->duration_ms, ...(array) $run->details]);
        $this->components->info(sprintf(
            'Restauration d\'essai réussie : %s (%d tables, %d migrations) en %d ms.',
            $run->path,
            $run->details['tables'] ?? 0,
            $run->details['migrations'] ?? 0,
            $run->duration_ms,
        ));

        return self::SUCCESS;
    }
}
