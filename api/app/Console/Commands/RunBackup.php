<?php

namespace App\Console\Commands;

use App\Models\BackupRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Sauvegarde nocturne (US-4.5) : refuse toute archive non chiffrée, puis délègue à backup:run
 * (pg_dump + fichiers durables → zip AES-256 → chaque destination). L'historique est écrit par
 * App\Listeners\Backups\RecordBackupRun.
 */
class RunBackup extends Command
{
    public const MIN_PASSWORD_LENGTH = 24;

    protected $signature = 'crm:backup';

    protected $description = 'Sauvegarde chiffrée de la base et des fichiers durables vers les destinations configurées';

    public function handle(): int
    {
        $password = (string) config('backup.backup.password');

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $message = 'BACKUP_ARCHIVE_PASSWORD absent ou trop court (minimum '.self::MIN_PASSWORD_LENGTH.' caractères) : '
                .'aucune archive non chiffrée n\'est produite.';
            BackupRun::record(BackupRun::KIND_BACKUP, BackupRun::FAILED, error: $message);
            Log::error('backup.refused', ['reason' => 'archive-password']);
            $this->components->error($message);

            return self::FAILURE;
        }

        return $this->call('backup:run');
    }
}
