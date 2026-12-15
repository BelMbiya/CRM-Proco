<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Observability\RequestId;
use App\Support\Observability\RequestStats;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Une ligne de log structurée par requête, écrite après l'envoi de la réponse (terminate) :
 * aucune latence ajoutée pour l'utilisateur.
 *
 * Minimisation : la route est journalisée par son NOM (ou son motif `v1/tickets/{ticket}`), jamais
 * l'URL réelle ni sa query string, qui peuvent contenir des données personnelles.
 */
class LogRequest
{
    /** Sonde de vie : interrogée en boucle par la supervision, sans intérêt dans les logs. */
    private const IGNORED_PATHS = ['up'];

    public function __construct(private readonly RequestStats $stats) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('crm.logging.requests') || in_array($request->path(), self::IGNORED_PATHS, true) || $request->isMethod('OPTIONS')) {
            return;
        }

        $started = $request->attributes->get(AssignRequestId::STARTED_AT);
        $duration = is_int($started) ? round((hrtime(true) - $started) / 1e6, 2) : 0.0;
        $status = $response->getStatusCode();
        $route = $request->route();
        $user = $request->user();

        $context = [
            'request_id' => $request->headers->get(RequestId::HEADER),
            'method' => $request->getMethod(),
            'route' => $route === null ? 'unmatched' : ($route->getName() ?? $route->uri()),
            'status' => $status,
            'duration_ms' => $duration,
            'queries' => $this->stats->queries,
            'user' => $user instanceof User ? $user->ulid : null,
            'ip' => $request->ip(),
        ];

        $level = match (true) {
            $status >= 500 => 'error',
            $duration >= (int) config('crm.logging.slow_request_ms') => 'warning',
            default => 'info',
        };

        Log::log($level, 'http.request', $context);
    }
}
