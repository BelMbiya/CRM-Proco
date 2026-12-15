<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        /*
         * Fichiers réellement publics du CRM (logo…) : public/images/{module}/…
         * Convention du projet. Les fichiers sensibles (pièces jointes, exports) vont sur le disque
         * privé `local` (storage/app/private) et sont servis via une Policy.
         */
        'public_images' => [
            'driver' => 'local',
            'root' => public_path('images'),
            // PUBLIC_IMAGES_URL=/images : URL relative, servie à l'adresse de la page (déploiement à une
            // seule adresse, sans nom de domaine). Par défaut : URL absolue d'APP_URL.
            'url' => rtrim((string) env('PUBLIC_IMAGES_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/images'), '/'),
            'visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // Sauvegardes (US-4.5) : copie locale (restauration rapide) hors du dossier de l'application…
        'backups' => [
            'driver' => 'local',
            'root' => env('BACKUP_LOCAL_PATH', storage_path('backups')),
            'throw' => true,
        ],

        // … et copie HORS SITE sur un stockage S3 compatible (AWS, Backblaze B2, Wasabi, MinIO…).
        // Seule protection contre la perte du serveur. Clés dédiées, droits limités au seau.
        'backups_s3' => [
            'driver' => 's3',
            'key' => env('BACKUP_S3_KEY'),
            'secret' => env('BACKUP_S3_SECRET'),
            'region' => env('BACKUP_S3_REGION', 'us-east-1'),
            'bucket' => env('BACKUP_S3_BUCKET'),
            'endpoint' => env('BACKUP_S3_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('BACKUP_S3_PATH_STYLE', false),
            'root' => env('BACKUP_S3_ROOT', 'crm'),
            'throw' => true,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
