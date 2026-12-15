<?php

namespace App\Http\Middleware;

use App\Services\System\Metrics\MetricsRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Métriques HTTP (US-4.3), comptées après l'envoi de la réponse (terminate). Une panne du cache
 * ne doit jamais faire échouer une requête : l'erreur est ignorée, la mesure seulement perdue.
 */
class RecordRequestMetrics
{
    private const IGNORED_PATHS = ['up'];

    public function __construct(private readonly MetricsRecorder $metrics) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (in_array($request->path(), self::IGNORED_PATHS, true) || $request->isMethod('OPTIONS')) {
            return;
        }

        $started = $request->attributes->get(AssignRequestId::STARTED_AT);
        $duration = is_int($started) ? (hrtime(true) - $started) / 1e6 : 0.0;

        try {
            $this->metrics->recordRequest($response->getStatusCode(), $duration);
        } catch (Throwable) {
            // Mesure perdue, service rendu.
        }
    }
}
