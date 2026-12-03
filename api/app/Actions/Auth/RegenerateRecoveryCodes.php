<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TwoFactorAuthenticator;
use Illuminate\Support\Facades\DB;

/**
 * Remplace TOUS les codes de récupération par un nouveau jeu : les anciens (utilisés ou non)
 * cessent immédiatement d'être valables. Le mot de passe est vérifié en amont
 * (RegenerateRecoveryCodesRequest).
 *
 * Concurrence : la ligne est verrouillée (même verrou que la consommation d'un code), donc une
 * consommation simultanée ne peut ni réécrire l'ancien jeu ni consommer un code périmé.
 */
class RegenerateRecoveryCodes
{
    public function __construct(
        private readonly TwoFactorAuthenticator $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<string> nouveaux codes (affichés une seule fois)
     */
    public function handle(User $user): array
    {
        abort_unless($user->hasTwoFactorEnabled(), 409, 'La double authentification n\'est pas active.');

        $codes = $this->twoFactor->generateRecoveryCodes();

        DB::transaction(function () use ($user, $codes): void {
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail()
                ->forceFill(['two_factor_recovery_codes' => $codes])->save();
            $user->forceFill(['two_factor_recovery_codes' => $codes])->syncOriginalAttribute('two_factor_recovery_codes');

            $this->audit->record('auth.two_factor.recovery_codes_regenerated', target: $user, actor: $user);
        });

        return $codes;
    }
}
