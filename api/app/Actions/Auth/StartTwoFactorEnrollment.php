<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Auth\TwoFactorAuthenticator;

/**
 * Étape 1 de l'enrôlement : génère un secret (non actif tant qu'il n'est pas confirmé).
 */
class StartTwoFactorEnrollment
{
    public function __construct(private readonly TwoFactorAuthenticator $twoFactor) {}

    /**
     * @return array{secret: string, otpauth_url: string, qr_svg: string}
     */
    public function handle(User $user): array
    {
        abort_if($user->hasTwoFactorEnabled(), 409, 'La double authentification est déjà active.');

        $secret = $this->twoFactor->generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_last_timestep' => null,
        ])->save();

        $url = $this->twoFactor->otpauthUrl($user, $secret);

        return [
            'secret' => $secret,
            'otpauth_url' => $url,
            'qr_svg' => $this->twoFactor->qrCodeSvg($url),
        ];
    }
}
