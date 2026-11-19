<?php

namespace App\Http\Middleware;

use App\Exceptions\Http\ProblemException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un rôle à privilèges sans 2FA active n'accède à aucune route métier (403 typé) :
 * le front reconnaît le `type` et redirige vers l'enrôlement.
 */
class EnsureTwoFactorEnrolled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->requiresTwoFactor() && ! $user->hasTwoFactorEnabled()) {
            throw ProblemException::twoFactorEnrollmentRequired();
        }

        return $next($request);
    }
}
