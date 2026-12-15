<?php

namespace App\Services\System\Health\Checks;

use App\Console\Commands\RunBackup;
use App\Models\BackupRun;
use App\Services\System\Health\CheckResult;
use App\Services\System\Health\HealthCheck;

/**
 * Sauvegardes (US-4.5) : une archive réussie de moins de 26 h, un essai de restauration réussi de
 * moins de 8 jours, un chiffrement et une copie hors site configurés.
 */
class BackupCheck implements HealthCheck
{
    private const MAX_BACKUP_AGE_HOURS = 26;

    private const MAX_VERIFY_AGE_DAYS = 8;

    public function key(): string
    {
        return 'backups';
    }

    public function label(): string
    {
        return 'Sauvegardes';
    }

    public function run(): CheckResult
    {
        $lastBackup = $this->latest(BackupRun::KIND_BACKUP, BackupRun::SUCCEEDED);
        $lastFailure = $this->latest(BackupRun::KIND_BACKUP, BackupRun::FAILED);
        $lastVerify = BackupRun::query()->where('kind', BackupRun::KIND_VERIFY)->latest('id')->first();

        $disks = array_values((array) config('backup.backup.destination.disks', []));
        $offsite = collect($disks)->contains(fn ($disk) => config("filesystems.disks.{$disk}.driver") === 's3');
        $encrypted = mb_strlen((string) config('backup.backup.password')) >= RunBackup::MIN_PASSWORD_LENGTH;

        $details = [
            'last_backup' => $lastBackup === null ? null : [
                'at' => $lastBackup->created_at->toIso8601String(),
                'disk' => $lastBackup->disk,
                'size_bytes' => $lastBackup->size_bytes,
            ],
            'last_failure' => $lastFailure === null ? null : [
                'at' => $lastFailure->created_at->toIso8601String(),
                'error' => $this->safe($lastFailure->error),
            ],
            'last_verify' => $lastVerify === null ? null : [
                'at' => $lastVerify->created_at->toIso8601String(),
                'status' => $lastVerify->status,
                'error' => $this->safe($lastVerify->error),
            ],
            'destinations' => $disks,
            'offsite' => $offsite,
            'encrypted' => $encrypted,
        ];

        if (! $encrypted) {
            return CheckResult::critical('Mot de passe d\'archive absent : aucune sauvegarde n\'est produite.', $details);
        }

        if ($lastBackup === null || $lastBackup->created_at->lt(now()->subHours(self::MAX_BACKUP_AGE_HOURS))) {
            return CheckResult::critical('Aucune sauvegarde réussie depuis plus de '.self::MAX_BACKUP_AGE_HOURS.' h.', $details);
        }

        if ($lastFailure !== null && $lastFailure->created_at->gt($lastBackup->created_at)) {
            return CheckResult::warning('La dernière tentative de sauvegarde a échoué sur une destination.', $details);
        }

        if (! $offsite) {
            return CheckResult::warning('Aucune copie hors site : la perte du serveur emporterait les sauvegardes.', $details);
        }

        if ($lastVerify === null || $lastVerify->created_at->lt(now()->subDays(self::MAX_VERIFY_AGE_DAYS))) {
            return CheckResult::warning('Aucun essai de restauration récent (hebdomadaire attendu).', $details);
        }

        if ($lastVerify->status === BackupRun::FAILED) {
            return CheckResult::warning('Le dernier essai de restauration a échoué.', $details);
        }

        $hours = (int) $lastBackup->created_at->diffInHours(now(), true);
        $age = $hours === 0 ? "il y a moins d'une heure" : "il y a {$hours} h";

        return CheckResult::ok("Dernière sauvegarde {$age}, restauration vérifiée.", $details);
    }

    private function latest(string $kind, string $status): ?BackupRun
    {
        return BackupRun::query()->where('kind', $kind)->where('status', $status)->latest('id')->first();
    }

    /** Message d'erreur sans chemin du serveur. */
    private function safe(?string $error): ?string
    {
        return $error === null ? null : str_replace([base_path(), str_replace('\\', '/', base_path())], '…', $error);
    }
}
