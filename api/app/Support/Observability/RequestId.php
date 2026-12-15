<?php

namespace App\Support\Observability;

use Illuminate\Support\Str;

/**
 * Identifiant de corrélation d'une requête : ULID généré, ou ULID/UUID transmis par le front.
 * Toute autre valeur entrante est ignorée (pas d'injection de lignes ni de contenu dans les logs).
 */
final class RequestId
{
    public const HEADER = 'X-Request-Id';

    /** Clé du Context Laravel : propagée automatiquement aux jobs mis en file. */
    public const CONTEXT_KEY = 'request_id';

    private const ACCEPTED = '/\A(?:[0-9A-HJKMNP-TV-Z]{26}|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\z/i';

    public static function fromIncoming(?string $incoming): string
    {
        return $incoming !== null && preg_match(self::ACCEPTED, $incoming) === 1
            ? $incoming
            : (string) Str::ulid();
    }
}
