<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité appliqués à toutes les réponses de l'API (OWASP A02).
 * L'API ne sert que du JSON : la CSP la plus restrictive possible s'applique.
 */
class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'no-referrer',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-site',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'; sandbox",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if ($name === 'Content-Security-Policy' && $this->isLocalDocumentation($request)) {
                continue;
            }

            $response->headers->set($name, $value);
        }

        if (app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($request->is('v1/*', 'v1')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        $response->headers->remove('X-Powered-By');

        return $response;
    }

    /**
     * La documentation OpenAPI (Scramble) charge son interface depuis un CDN :
     * elle n'est servie qu'en local, où la CSP est levée pour ses seules routes.
     */
    private function isLocalDocumentation(Request $request): bool
    {
        return app()->isLocal() && $request->is('docs/api', 'docs/api.json');
    }
}
