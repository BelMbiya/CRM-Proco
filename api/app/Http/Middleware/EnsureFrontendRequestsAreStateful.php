<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful as SanctumStateful;
use Laravel\Sanctum\Sanctum;

/**
 * Sanctum ne donne la session qu'aux requêtes dont le Referer ou l'Origin désigne le front déclaré.
 *
 * Déploiement « une seule adresse » (SANCTUM_STATEFUL_DOMAINS=same-origin) : le front envoie
 * `Referrer-Policy: no-referrer` et un GET de même origine ne porte pas d'en-tête Origin. Sans autre
 * signal, GET /v1/auth/me arriverait sans session (retour à la connexion juste après la 2FA).
 *
 * Complément : `Sec-Fetch-Site: same-origin`. Cet en-tête est posé par le navigateur lui-même
 * (en-tête interdit : ni un script de la page ni un site tiers ne peut le fixer) ; un site tiers
 * produit `cross-site`, un sous-domaine `same-site`, une saisie directe `none` — tous refusés.
 * Inactif hors mode même origine (domaines déclarés explicitement : comportement de Sanctum inchangé).
 *
 * Remplace le middleware de Sanctum dans le conteneur (AppServiceProvider) ; `handle()` appelle
 * `static::fromFrontend()`, donc cette version.
 */
class EnsureFrontendRequestsAreStateful extends SanctumStateful
{
    /**
     * @param  Request  $request
     */
    public static function fromFrontend($request)
    {
        if (parent::fromFrontend($request)) {
            return true;
        }

        $stateful = (array) config('sanctum.stateful', []);

        return in_array(Sanctum::$currentRequestHostPlaceholder, $stateful, true)
            && $request->headers->get('Sec-Fetch-Site') === 'same-origin';
    }
}
