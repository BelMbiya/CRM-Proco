<?php

namespace App\Support\Observability;

/**
 * Compteurs de la requête en cours (liaison « scoped » : remise à zéro à chaque requête, Octane compris).
 */
final class RequestStats
{
    public int $queries = 0;
}
