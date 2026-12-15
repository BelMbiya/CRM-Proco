<?php

use App\Notifications\Backups\SuperAdminBackupNotifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;

/*
 * Sauvegardes (US-4.5) — spatie/laravel-backup, piloté par nos commandes :
 *  - crm:backup         : refuse toute archive non chiffrée, puis lance backup:run ;
 *  - backup:clean       : rétention ;
 *  - backup:monitor     : alerte si la dernière archive est trop ancienne ou le stockage saturé ;
 *  - crm:backup:verify  : restauration d'essai hebdomadaire dans une base jetable.
 * Planification : routes/console.php. Procédure : docs/exploitation/sauvegardes.md.
 */

// Destinations, dans l'ordre : copie locale (restauration rapide) puis hors site (perte du serveur).
// Production : BACKUP_DISKS=backups,backups_s3 (disques déclarés dans config/filesystems.php).
$disks = array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_DISKS', 'backups')))));

return [

    'backup' => [

        // Nom du dossier des archives sur chaque destination.
        'name' => env('BACKUP_NAME', env('APP_NAME', 'crm')),

        'source' => [
            'files' => [
                // Fichiers DURABLES seulement : pièces jointes des tickets et logos de l'entreprise.
                // Exclus : exports et listes importées (temporaires, données personnelles, purgés sous 24 h).
                'include' => [
                    storage_path('app/private/attachments'),
                    public_path('images/branding'),
                ],
                'exclude' => [],
                'follow_links' => false,
                'ignore_unreadable_directories' => false,
                'relative_path' => base_path(),
            ],

            // Format pg_dump « custom » : voir config/database.php (connections.pgsql_direct.dump).
            // Connexion directe : pg_dump ne passe jamais par PgBouncer (mode transaction).
            'databases' => ['pgsql_direct'],
        ],

        'database_dump_compressor' => null,
        'database_dump_file_timestamp_format' => null,
        'database_dump_filename_base' => 'database',
        'database_dump_file_extension' => 'dump',

        'destination' => [
            'compression_method' => ZipArchive::CM_DEFAULT,
            'compression_level' => 9,
            'filename_prefix' => '',
            'disks' => $disks,
            // Une destination en panne (S3 injoignable) n'empêche pas les autres copies ; l'échec est signalé.
            'continue_on_failure' => true,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        // Chiffrement AES-256 de l'archive. Sans ce mot de passe (≥ 24 caractères), crm:backup refuse
        // de produire une archive. À conserver HORS du serveur (coffre de mots de passe) : sans lui,
        // aucune restauration n'est possible.
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),
        'encryption' => 'default',

        // Contrôle d'intégrité de l'archive après écriture.
        'verify_backup' => true,

        'tries' => 1,
        'retry_delay' => 0,
    ],

    'notifications' => [
        // Un e-mail seulement en cas de problème : un succès quotidien noierait les vraies alertes.
        'notifications' => [
            BackupHasFailedNotification::class => ['mail'],
            UnhealthyBackupWasFoundNotification::class => ['mail'],
            CleanupHasFailedNotification::class => ['mail'],
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class => [],
        ],

        // Destinataires : les super-administrateurs actifs.
        'notifiable' => SuperAdminBackupNotifiable::class,

        'mail' => [
            // Exigé par le paquet (adresse valide) mais non utilisé : SuperAdminBackupNotifiable fournit les destinataires.
            'to' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
                'name' => env('MAIL_FROM_NAME', 'CRM'),
            ],
        ],

        'slack' => ['webhook_url' => '', 'channel' => null, 'username' => null, 'icon' => null],
        'discord' => ['webhook_url' => '', 'username' => '', 'avatar_url' => ''],
        'webhook' => ['url' => ''],
    ],

    'log_channel' => null,

    'monitor_backups' => [
        [
            'name' => env('BACKUP_NAME', env('APP_NAME', 'crm')),
            'disks' => $disks,
            'health_checks' => [
                // Sauvegarde nocturne : plus d'un jour sans archive = alerte.
                MaximumAgeInDays::class => 1,
                MaximumStorageInMegabytes::class => (int) env('BACKUP_MAX_STORAGE_MB', 20000),
            ],
        ],
    ],

    'cleanup' => [
        'strategy' => DefaultStrategy::class,

        // 7 quotidiennes, 4 hebdomadaires, 6 mensuelles, 1 annuelle.
        'default_strategy' => [
            'keep_all_backups_for_days' => 7,
            'keep_daily_backups_for_days' => 7,
            'keep_weekly_backups_for_weeks' => 4,
            'keep_monthly_backups_for_months' => 6,
            'keep_yearly_backups_for_years' => 1,
            'delete_oldest_backups_when_using_more_megabytes_than' => (int) env('BACKUP_MAX_STORAGE_MB', 20000),
        ],

        'tries' => 1,
        'retry_delay' => 0,
    ],

];
