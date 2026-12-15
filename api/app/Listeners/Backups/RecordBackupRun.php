<?php

namespace App\Listeners\Backups;

use App\Models\BackupRun;
use Illuminate\Support\Facades\Log;
use Spatie\Backup\BackupDestination\BackupDestination;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Throwable;

/**
 * Observer des événements de spatie/laravel-backup : une ligne d'historique par destination,
 * plus une ligne de log structurée (US-4.1).
 */
class RecordBackupRun
{
    public function handleSuccess(BackupWasSuccessful $event): void
    {
        $newest = null;

        try {
            $newest = BackupDestination::create($event->diskName, $event->backupName)->newestBackup();
        } catch (Throwable) {
            // Destination illisible juste après l'écriture : la sauvegarde reste comptée comme réussie.
        }

        $run = BackupRun::record(
            BackupRun::KIND_BACKUP,
            BackupRun::SUCCEEDED,
            disk: $event->diskName,
            path: $newest?->path(),
            sizeBytes: $newest === null ? null : (int) $newest->sizeInBytes(),
        );

        Log::info('backup.succeeded', ['disk' => $run->disk, 'path' => $run->path, 'size_bytes' => $run->size_bytes]);
    }

    public function handleFailure(BackupHasFailed $event): void
    {
        BackupRun::record(BackupRun::KIND_BACKUP, BackupRun::FAILED, disk: $event->diskName, error: $event->exception->getMessage());

        Log::error('backup.failed', ['disk' => $event->diskName, 'exception_class' => $event->exception::class, 'exception' => mb_substr($event->exception->getMessage(), 0, 500)]);
    }
}
