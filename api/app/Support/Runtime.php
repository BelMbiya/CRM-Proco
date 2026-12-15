<?php

namespace App\Support;

/**
 * Nature du processus courant. Sous Laravel Octane, les workers HTTP sont des processus console
 * (runningInConsole() vrai) : il faut les reconnaître pour leur appliquer les règles du web
 * (garde-fous PostgreSQL, contrôle de configuration de production).
 */
final class Runtime
{
    /** Posée par `octane:start` dans l'environnement des workers (RoadRunner, FrankenPHP, Swoole). */
    public const OCTANE_FLAG = 'LARAVEL_OCTANE';

    public static function isOctane(): bool
    {
        $flag = $_SERVER[self::OCTANE_FLAG] ?? $_ENV[self::OCTANE_FLAG] ?? getenv(self::OCTANE_FLAG);

        return filter_var($flag, FILTER_VALIDATE_BOOL);
    }

    public static function servesHttp(bool $console, bool $octane): bool
    {
        return ! $console || $octane;
    }

    /** @return 'web'|'console' */
    public static function databaseProfile(bool $console, bool $unitTests, bool $octane): string
    {
        return $console && ! $unitTests && ! $octane ? 'console' : 'web';
    }
}
