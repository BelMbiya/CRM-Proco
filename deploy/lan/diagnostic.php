<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;

/*
 * Diagnostic de l'API, inclus dans crm-installation-complete.sh (assembler.sh). Usage : php diagnostic.php <dossier api>
 * Affiche une seule ligne « CODE|message » : la première panne trouvée, ou « OK| ».
 * Lecture seule. N'affiche jamais de mot de passe.
 */

$api = $argv[1];
chdir($api);
require $api.'/vendor/autoload.php';

function verdict(string $code, string $message = ''): never
{
    $message = trim((string) preg_replace('/\s+/', ' ', $message));
    foreach (['database.connections.'.config('database.default').'.password', 'database.redis.default.password'] as $key) {
        $secret = (string) config($key);
        if ($secret !== '') {
            $message = str_replace($secret, '***', $message);
        }
    }
    echo $code.'|'.substr($message, 0, 400)."\n";
    exit(0);
}

$app = require $api.'/bootstrap/app.php';

try {
    $app->make(Kernel::class)->bootstrap();
} catch (Throwable $e) {
    echo 'DEMARRAGE|'.substr((string) preg_replace('/\s+/', ' ', $e->getMessage()), 0, 400)."\n";
    exit(0);
}

$driver = config('database.connections.'.config('database.default').'.driver');
if ($driver === 'pgsql' && ! extension_loaded('pdo_pgsql')) {
    verdict('EXTENSION', 'pgsql');
}

$redis = in_array('redis', [config('cache.default'), config('session.driver'), config('queue.default')], true);
if ($redis && config('database.redis.client') === 'phpredis' && ! extension_loaded('redis')) {
    verdict('EXTENSION', 'redis');
}

try {
    DB::connection()->getPdo();
} catch (Throwable $e) {
    $m = $e->getMessage();
    verdict(match (true) {
        (bool) preg_match('/password authentication failed|no password supplied|role ".*" does not exist|SCRAM/i', $m) => 'BASE_IDENTIFIANTS',
        (bool) preg_match('/database ".*" does not exist/i', $m) => 'BASE_ABSENTE',
        (bool) preg_match('/refused|timed? ?out|could not connect|no such file|unreachable/i', $m) => 'BASE_ARRETEE',
        default => 'BASE',
    }, $m);
}

try {
    $migrator = $app->make('migrator');
    $files = $migrator->getMigrationFiles([$api.'/database/migrations', ...$migrator->paths()]);
    $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
    $pending = count(array_diff(array_keys($files), $ran));
    if ($pending > 0 && ! getenv('CRM_IGNORER_MIGRATIONS')) {
        verdict($ran === [] ? 'BASE_VIDE' : 'MIGRATIONS', (string) $pending);
    }
} catch (Throwable $e) {
    verdict('BASE', $e->getMessage());
}

try {
    if ($redis) {
        Redis::connection()->ping();
    }
    Cache::put('crm:diagnostic', 1, 5);
} catch (Throwable $e) {
    verdict($redis ? 'REDIS' : 'CACHE', $e->getMessage());
}

// Les appels de la page d'accueil, avec l'exception d'origine que l'API masque derrière un « 500 ».
$cause = null;
Event::listen(
    MessageLogged::class,
    function ($log) use (&$cause) {
        $cause = $log->context['exception'] ?? $cause;
    },
);
foreach (['/v1/branding' => 200, '/v1/auth/me' => 401] as $path => $expected) {
    $request = Request::create($path, 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    try {
        $status = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request)->getStatusCode();
    } catch (Throwable $e) {
        [$status, $cause] = [500, $e];
    }
    if ($status !== $expected) {
        verdict('REPONSE', $path.' répond '.$status.($cause instanceof Throwable
            ? ' : '.$cause::class.' : '.$cause->getMessage().' ('.str_replace($api.'/', '', $cause->getFile()).':'.$cause->getLine().')'
            : ''));
    }
}

verdict('OK');
