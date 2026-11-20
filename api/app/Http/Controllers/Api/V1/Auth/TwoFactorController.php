<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ConfirmTwoFactorEnrollment;
use App\Actions\Auth\DisableTwoFactor;
use App\Actions\Auth\RegenerateRecoveryCodes;
use App\Actions\Auth\StartTwoFactorEnrollment;
use App\Actions\Auth\VerifyTwoFactorChallenge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConfirmTwoFactorRequest;
use App\Http\Requests\Auth\DisableTwoFactorRequest;
use App\Http\Requests\Auth\RegenerateRecoveryCodesRequest;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Models\User;
use App\Services\Auth\SessionAuthenticator;
use App\Services\Auth\TwoFactorChallenge;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TwoFactorController extends Controller
{
    /**
     * Démarrer l'enrôlement 2FA.
     *
     * Renvoie le secret (saisie manuelle), l'URL otpauth et le QR code SVG.
     */
    public function store(Request $request, StartTwoFactorEnrollment $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($this->user($request))]);
    }

    /**
     * Confirmer l'enrôlement 2FA.
     *
     * Renvoie les codes de récupération : ils ne seront plus jamais affichés.
     */
    public function confirm(ConfirmTwoFactorRequest $request, ConfirmTwoFactorEnrollment $action): JsonResponse
    {
        $codes = $action->handle($this->user($request), $request->string('code')->toString());

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    /**
     * Régénérer les codes de récupération.
     *
     * Exige le mot de passe actuel. Tous les codes précédents deviennent invalides ; les nouveaux
     * ne seront plus jamais affichés.
     */
    public function regenerateRecoveryCodes(RegenerateRecoveryCodesRequest $request, RegenerateRecoveryCodes $action): JsonResponse
    {
        $codes = $action->handle($this->user($request));

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    /**
     * Désactiver la 2FA (interdit pour les rôles qui l'exigent).
     */
    public function destroy(DisableTwoFactorRequest $request, DisableTwoFactor $action): Response
    {
        $action->handle($this->user($request));

        return response()->noContent();
    }

    /**
     * Second facteur de connexion.
     *
     * À appeler après une connexion qui a renvoyé `two_factor_required`. Valable 5 minutes.
     *
     * @unauthenticated
     */
    public function challenge(
        TwoFactorChallengeRequest $request,
        TwoFactorChallenge $challenge,
        VerifyTwoFactorChallenge $verify,
        SessionAuthenticator $sessions,
    ): Response {
        $user = $challenge->pendingUser($request) ?? throw new AuthenticationException;

        $method = $verify->handle(
            $user,
            $request->filled('code') ? $request->string('code')->toString() : null,
            $request->filled('recovery_code') ? $request->string('recovery_code')->toString() : null,
        );

        $challenge->clear($request);
        $sessions->login($request, $user, $method);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
