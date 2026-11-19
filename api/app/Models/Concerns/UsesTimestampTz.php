<?php

namespace App\Models\Concerns;

/**
 * Colonnes `timestamptz` : les dates sont écrites AVEC leur décalage (ex. 2026-11-19 10:15:00+0000).
 * Sans lui, PostgreSQL interprète la valeur dans le fuseau de la session : sur un serveur réglé
 * en heure locale, une échéance (verrouillage, expiration d'invitation…) serait décalée.
 */
trait UsesTimestampTz
{
    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:sO';
    }
}
