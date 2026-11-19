<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\AttemptLogin;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\SessionAuthenticator;
use App\Services\Auth\TwoFactorChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Ouverture et fermeture de session. Orchestration uniquement.
 */
class SessionController extends Controller
{
    public function __construct(private readonly SessionAuthenticator $sessions) {}

    /**
     * Connexion.
     *
     * Le front doit d'abord appeler `GET /sanctum/csrf-cookie`.
     * - 204 : session ouverte (cookie HttpOnly), aucun jeton renvoyé ;
     * - 200 `{"two_factor_required": true}` : envoyer le code à `POST /v1/auth/two-factor/challenge`.
     *
     * @unauthenticated
     */
    public function store(LoginRequest $request, AttemptLogin $attemptLogin, TwoFactorChallenge $challenge): Response|JsonResponse
    {
        $user = $attemptLogin->handle($request->toCredentials());

        if ($user->hasTwoFactorEnabled()) {
            $challenge->begin($request, $user);

            return response()->json(['two_factor_required' => true]);
        }

        $this->sessions->login($request, $user);

        return response()->noContent();
    }

    /**
     * Déconnexion.
     */
    public function destroy(Request $request): Response
    {
        $this->sessions->logout($request);

        return response()->noContent();
    }
}
