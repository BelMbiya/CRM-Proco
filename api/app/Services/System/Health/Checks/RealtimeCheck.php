<?php

namespace App\Services\System\Health\Checks;

use App\Services\System\Health\CheckResult;
use App\Services\System\Health\HealthCheck;

/**
 * Serveur temps réel (Reverb) : simple ouverture de connexion TCP, bornée à 0,5 s.
 */
class RealtimeCheck implements HealthCheck
{
    public function key(): string
    {
        return 'realtime';
    }

    public function label(): string
    {
        return 'Temps réel';
    }

    public function run(): CheckResult
    {
        if (config('broadcasting.default') !== 'reverb') {
            return CheckResult::ok('Désactivé dans la configuration (mises à jour par rafraîchissement).', ['enabled' => false]);
        }

        $host = (string) config('reverb.servers.reverb.host', '127.0.0.1');
        $host = $host === '0.0.0.0' ? '127.0.0.1' : $host;
        $port = (int) config('reverb.servers.reverb.port', 8080);

        $socket = @fsockopen($host, $port, $errno, $error, 0.5);

        if ($socket === false) {
            return CheckResult::critical('Serveur temps réel injoignable : les écrans ne se mettent plus à jour seuls.', ['enabled' => true]);
        }

        fclose($socket);

        return CheckResult::ok('Joignable.', ['enabled' => true]);
    }
}
