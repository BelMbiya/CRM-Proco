<?php

use App\Http\Middleware\EnsureFrontendRequestsAreStateful as SameOriginStateful;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\Sanctum;

/*
 * Déploiement « une seule adresse » (front et API derrière le même Nginx, sans nom de domaine) :
 * SANCTUM_STATEFUL_DOMAINS=same-origin rend « avec session » les requêtes dont la page d'origine
 * est sur l'adresse même de la requête (localhost sur le poste, IP du poste depuis le réseau),
 * et elles seules.
 */

/** Recharge config/sanctum.php avec la variable donnée (la config est lue au démarrage). */
function statefulFor(string $value): array
{
    $previous = [$_SERVER['SANCTUM_STATEFUL_DOMAINS'] ?? null, $_ENV['SANCTUM_STATEFUL_DOMAINS'] ?? null];
    $_SERVER['SANCTUM_STATEFUL_DOMAINS'] = $_ENV['SANCTUM_STATEFUL_DOMAINS'] = $value;
    putenv("SANCTUM_STATEFUL_DOMAINS={$value}");

    try {
        return (require config_path('sanctum.php'))['stateful'];
    } finally {
        [$server, $env] = $previous;
        if ($server === null) {
            unset($_SERVER['SANCTUM_STATEFUL_DOMAINS']);
        } else {
            $_SERVER['SANCTUM_STATEFUL_DOMAINS'] = $server;
        }
        if ($env === null) {
            unset($_ENV['SANCTUM_STATEFUL_DOMAINS']);
        } else {
            $_ENV['SANCTUM_STATEFUL_DOMAINS'] = $env;
        }
        putenv('SANCTUM_STATEFUL_DOMAINS');
    }
}

function requestFrom(string $host, ?string $referer): Request
{
    $request = Request::create("http://{$host}/v1/auth/me");
    if ($referer !== null) {
        $request->headers->set('referer', $referer);
    }

    return $request;
}

it('traduit « same-origin » en hôte de la requête courante, sans toucher aux autres entrées', function () {
    expect(statefulFor('same-origin, localhost:3000'))
        ->toBe([Sanctum::$currentRequestHostPlaceholder, 'localhost:3000']);
});

it('accepte la session pour une page servie à la même adresse, quelle que soit cette adresse', function (string $host) {
    config(['sanctum.stateful' => statefulFor('same-origin')]);

    expect(EnsureFrontendRequestsAreStateful::fromFrontend(requestFrom($host, "http://{$host}/connexion")))->toBeTrue();
})->with(['localhost', '192.168.1.20', '10.0.0.5:8080']);

it('🛡️ refuse la session à une page d\'une autre origine (site tiers, autre port)', function (string $referer) {
    config(['sanctum.stateful' => statefulFor('same-origin')]);

    expect(EnsureFrontendRequestsAreStateful::fromFrontend(requestFrom('192.168.1.20', $referer)))->toBeFalse();
})->with([
    'site tiers' => 'http://attaquant.example/piege',
    'sous-chaîne de l\'hôte' => 'http://192.168.1.20.attaquant.example/',
    'autre port' => 'http://192.168.1.20:4444/',
]);

it('🛡️ sans Referer ni Origin, pas de session (appel hors navigateur)', function () {
    config(['sanctum.stateful' => statefulFor('same-origin')]);

    expect(SameOriginStateful::fromFrontend(requestFrom('192.168.1.20', null)))->toBeFalse();
});

/*
 * Le front envoie « Referrer-Policy: no-referrer » et un GET de même origine ne porte pas d'en-tête
 * Origin : sans autre signal, GET /v1/auth/me arriverait sans session (retour à la connexion après la
 * 2FA). Sec-Fetch-Site, posé par le navigateur lui-même (non modifiable par un script), le complète.
 */
function fetchFrom(string $site, ?string $origin = null): Request
{
    $request = Request::create('http://192.168.1.20/v1/auth/me');
    $request->headers->set('Sec-Fetch-Site', $site);
    if ($origin !== null) {
        $request->headers->set('Origin', $origin);
    }

    return $request;
}

it('accepte la session pour un GET de même origine sans Referer ni Origin (Sec-Fetch-Site)', function () {
    config(['sanctum.stateful' => statefulFor('same-origin')]);

    expect(SameOriginStateful::fromFrontend(fetchFrom('same-origin')))->toBeTrue();
});

it('🛡️ refuse Sec-Fetch-Site autre que same-origin (site tiers, sous-domaine, saisie directe)', function (string $site) {
    config(['sanctum.stateful' => statefulFor('same-origin')]);

    expect(SameOriginStateful::fromFrontend(fetchFrom($site)))->toBeFalse();
})->with(['cross-site', 'same-site', 'none']);

it('🛡️ ignore Sec-Fetch-Site hors mode même origine (domaines déclarés explicitement)', function () {
    config(['sanctum.stateful' => statefulFor('crm.entreprise.test')]);

    expect(SameOriginStateful::fromFrontend(fetchFrom('same-origin')))->toBeFalse();
});

it('est le middleware réellement utilisé par la pile API de Sanctum', function () {
    expect(app(EnsureFrontendRequestsAreStateful::class))
        ->toBeInstanceOf(SameOriginStateful::class);
});
