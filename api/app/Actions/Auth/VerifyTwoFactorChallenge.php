<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TwoFactorAuthenticator;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Vérifie le second facteur de connexion : code TOTP ou code de récupération.
 */
class VerifyTwoFactorChallenge
{
    public function __construct(
        private readonly TwoFactorAuthenticator $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return 'totp'|'recovery_code' méthode utilisée (tracée dans l'audit de connexion)
     */
    public function handle(
        User $user,
        #[SensitiveParameter] ?string $code,
        #[SensitiveParameter] ?string $recoveryCode,
    ): string {
        if ($code !== null) {
            if ($this->twoFactor->verifyTotp($user, $code)) {
                return 'totp';
            }

            throw ValidationException::withMessages(['code' => 'Code invalide.']);
        }

        if ($recoveryCode !== null && $this->twoFactor->consumeRecoveryCode($user, $recoveryCode)) {
            $this->audit->record(
                'auth.two_factor.recovery_code_used',
                target: $user,
                metadata: ['remaining' => count($user->two_factor_recovery_codes ?? [])],
                actor: $user,
            );

            return 'recovery_code';
        }

        throw ValidationException::withMessages(['recovery_code' => 'Code de récupération invalide.']);
    }
}
