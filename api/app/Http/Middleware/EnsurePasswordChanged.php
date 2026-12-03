<?php

namespace App\Http\Middleware;

use App\Exceptions\Http\ProblemException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compte au mot de passe temporaire : aucune route métier (ni l'enrôlement 2FA) tant que
 * l'utilisateur n'a pas choisi son mot de passe (403 typé, le front redirige vers le formulaire).
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->must_change_password) {
            throw ProblemException::passwordChangeRequired();
        }

        return $next($request);
    }
}
