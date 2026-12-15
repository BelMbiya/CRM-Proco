<?php

namespace App\Support;

use App\Console\Commands\RunBackup;
use App\Services\Tickets\AttachmentInspector;
use RuntimeException;

/**
 * Contrôle de configuration de production (OWASP A02 — mauvaise configuration).
 *
 * Utilisé :
 *  - au démarrage HTTP en production : une instance mal configurée refuse de servir ;
 *  - par la commande `crm:check-production` (diagnostic avant mise en ligne).
 */
class ProductionReadiness
{
    private const STRONG_HASH_DRIVERS = ['argon2id', 'argon', 'bcrypt'];

    /**
     * @return list<string> problèmes détectés (vide = conforme)
     */
    public function violations(): array
    {
        $violations = [];

        if (config('app.debug') === true) {
            $violations[] = 'APP_DEBUG doit être false : les traces d\'erreur exposent le code et la configuration.';
        }

        if (blank(config('app.key'))) {
            $violations[] = 'APP_KEY est absente : sessions, cookies et secrets 2FA ne peuvent pas être chiffrés.';
        }

        if (config('session.secure') !== true) {
            $violations[] = 'SESSION_SECURE_COOKIE doit être true : le cookie de session ne doit circuler qu\'en HTTPS.';
        }

        if (config('session.http_only') !== true) {
            $violations[] = 'SESSION_HTTP_ONLY doit être true : le cookie de session ne doit pas être lisible en JavaScript.';
        }

        if (! in_array(config('session.same_site'), ['lax', 'strict'], true)) {
            $violations[] = 'SESSION_SAME_SITE doit valoir lax ou strict (protection CSRF).';
        }

        if (config('session.encrypt') !== true) {
            $violations[] = 'SESSION_ENCRYPT doit être true : les données de session sont stockées en base.';
        }

        if (! str_starts_with((string) config('app.url'), 'https://')) {
            $violations[] = 'APP_URL doit être en https://.';
        }

        if (! str_starts_with((string) config('crm.frontend_url'), 'https://')) {
            $violations[] = 'FRONTEND_URL doit être en https:// (liens d\'invitation, CORS).';
        }

        /** @var list<string> $origins */
        $origins = (array) config('cors.allowed_origins', []);

        if ($origins === [] || collect($origins)->contains(fn (string $o) => $o === '*' || ! str_starts_with($o, 'https://'))) {
            $violations[] = 'CORS : les origines autorisées doivent être explicites et en https:// (jamais « * »).';
        }

        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $violations[] = 'MAIL_MAILER ne doit pas valoir log ou array : aucun e-mail (invitations, alertes) ne partirait.';
        }

        if (! in_array(config('hashing.driver'), self::STRONG_HASH_DRIVERS, true)) {
            $violations[] = 'HASH_DRIVER doit être argon2id (recommandé) ou bcrypt.';
        }

        return [...$violations, ...$this->redisViolations()];
    }

    /**
     * Redis (cache, sessions, limites de débit, files) : facultatif — sans lui, les pilotes base de
     * données restent actifs. S'il est utilisé, il doit être authentifié et réellement joignable
     * par le client choisi (sinon panne à la première requête plutôt qu'au démarrage).
     *
     * @return list<string>
     */
    private function redisViolations(): array
    {
        $users = array_filter([
            'CACHE_STORE' => config('cache.default') === 'redis',
            'SESSION_DRIVER' => config('session.driver') === 'redis',
            'QUEUE_CONNECTION' => config('queue.default') === 'redis',
        ]);

        if ($users === []) {
            return [];
        }

        $violations = [];
        $services = implode(', ', array_keys($users));

        if (blank(config('database.redis.default.password')) && blank(config('database.redis.default.url'))) {
            $violations[] = "REDIS_PASSWORD est requis ({$services} sur Redis) : un Redis sans authentification expose sessions et files.";
        }

        if (config('database.redis.client') === 'phpredis' && ! extension_loaded('redis')) {
            $violations[] = "L'extension PHP phpredis est absente alors que {$services} utilise(nt) Redis : installer l'extension phpredis.";
        }

        return $violations;
    }

    /**
     * Points non bloquants mais à corriger avant ouverture (fonctionnalités dégradées).
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        $warnings = [];
        // Pièces jointes jusqu'à 10 Mo : le corps multipart dépasse légèrement la taille du fichier.
        $required = (AttachmentInspector::MAX_KILOBYTES + 512) * 1024;

        foreach (['upload_max_filesize', 'post_max_size'] as $directive) {
            if ($this->iniBytes($directive) < $required) {
                $warnings[] = sprintf(
                    'PHP %s = %s : trop bas pour des pièces jointes de 10 Mo (minimum conseillé : 11M ; penser aussi à client_max_body_size côté Nginx).',
                    $directive,
                    (string) ini_get($directive),
                );
            }
        }

        return [...$warnings, ...$this->backupWarnings(), ...$this->deploymentWarnings()];
    }

    /**
     * Sauvegardes (US-4.5) : signalées sans bloquer le service (une sauvegarde mal réglée ne doit pas
     * rendre le CRM indisponible), mais affichées par crm:check-production et l'écran Supervision.
     *
     * @return list<string>
     */
    private function backupWarnings(): array
    {
        $warnings = [];

        if (mb_strlen((string) config('backup.backup.password')) < RunBackup::MIN_PASSWORD_LENGTH) {
            $warnings[] = 'BACKUP_ARCHIVE_PASSWORD absent ou trop court (24 caractères minimum) : aucune sauvegarde n\'est produite.';
        }

        $disks = (array) config('backup.backup.destination.disks', []);
        $offsite = collect($disks)->contains(fn ($disk) => config("filesystems.disks.{$disk}.driver") === 's3');

        if (! $offsite) {
            $warnings[] = 'Aucune copie de sauvegarde hors site (BACKUP_DISKS sans destination S3) : la perte du serveur emporterait les sauvegardes.';
        }

        return $warnings;
    }

    /**
     * Exploitation (US-4.4) : traitements de fond réellement asynchrones, version identifiable.
     *
     * @return list<string>
     */
    private function deploymentWarnings(): array
    {
        $warnings = [];

        if (config('queue.default') === 'sync') {
            $warnings[] = 'QUEUE_CONNECTION=sync : exports, imports et e-mails s\'exécutent pendant la requête (lenteurs, délais dépassés). Choisir database ou redis et lancer les workers (deploy/supervisor).';
        }

        if (in_array((string) config('crm.version'), ['', 'dev'], true)) {
            $warnings[] = 'APP_VERSION non renseignée : la version déployée n\'apparaît ni dans la Supervision ni dans les logs (posée par deploy/deploy.sh).';
        }

        return $warnings;
    }

    /**
     * Valeur d'une directive PHP de taille (« 2M », « 1G », « 0 » = illimité) en octets.
     */
    protected function iniBytes(string $directive): int
    {
        $value = trim((string) ini_get($directive));

        if ($value === '' || $value === '0' || $value === '-1') {
            return PHP_INT_MAX;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * @throws RuntimeException en production si la configuration est dangereuse
     */
    public function enforce(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $violations = $this->violations();

        if ($violations !== []) {
            throw new RuntimeException("Démarrage refusé, configuration de production non conforme :\n- ".implode("\n- ", $violations));
        }
    }
}
