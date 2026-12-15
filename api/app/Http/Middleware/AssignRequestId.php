<?php

namespace App\Http\Middleware;

use App\Support\Observability\RequestId;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Premier maillon de la chaîne : attribue l'identifiant de corrélation et l'heure de début.
 * L'identifiant est placé dans le Context Laravel (toutes les lignes de log, jobs compris) et
 * renvoyé dans l'en-tête X-Request-Id de chaque réponse, erreurs comprises.
 */
class AssignRequestId
{
    public const STARTED_AT = 'crm.started_at';

    public function handle(Request $request, Closure $next): Response
    {
        $id = RequestId::fromIncoming($request->headers->get(RequestId::HEADER));

        $request->headers->set(RequestId::HEADER, $id);
        $request->attributes->set(self::STARTED_AT, hrtime(true));
        Context::add(RequestId::CONTEXT_KEY, $id);

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set(RequestId::HEADER, $id);

        return $response;
    }
}
