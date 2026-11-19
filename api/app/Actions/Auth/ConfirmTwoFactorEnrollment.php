<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TwoFactorAuthenticator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Étape 2 de l'enrôlement : un premier code valide prouve que l'application est bien configurée.
 */
class ConfirmTwoFactorEnrollment
{
    public function __construct(
        private readonly TwoFactorAuthenticator $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<string> codes de récupération (affichés une seule fois)
     */
    public function handle(User $user, #[SensitiveParameter] string $code): array
    {
        abort_if($user->hasTwoFactorEnabled(), 409, 'La double authentification est déjà active.');
        abort_if($user->two_factor_secret === null, 409, 'Aucun enrôlement en cours.');

        if (! $this->twoFactor->verifyTotp($user, $code)) {
            throw ValidationException::withMessages(['code' => 'Code invalide.']);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();

        DB::transaction(function () use ($user, $codes): void {
            $user->forceFill([
                'two_factor_recovery_codes' => $codes,
                'two_factor_confirmed_at' => now(),
            ])->save();

            $this->audit->record('auth.two_factor.enabled', target: $user, actor: $user);
        });

        return $codes;
    }
}
