<?php

namespace App\Services\Audit;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

/**
 * Trace les refus d'autorisation d'un utilisateur connecté (OWASP A09) : une série de 403
 * est le signe d'une exploration de l'API ou d'un compte compromis.
 * Les refus « attendus » et typés (ex. enrôlement 2FA requis) ne sont pas tracés.
 */
class AccessDeniedRecorder
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function recordIfDenied(Throwable $e, Request $request): void
    {
        // Les ProblemException typées (ex. enrôlement 2FA requis) ne sont pas des AccessDeniedHttpException.
        $isDenial = $e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException;

        $user = $request->user();

        if (! $isDenial || ! $user instanceof User) {
            return;
        }

        try {
            $this->audit->record('security.access_denied', metadata: [
                'method' => $request->method(),
                'route' => $request->route()?->getName() ?? $request->path(),
            ], actor: $user);
        } catch (Throwable $auditFailure) {
            // L'échec de la trace ne doit pas masquer la réponse 403 d'origine.
            report($auditFailure);
        }
    }
}
