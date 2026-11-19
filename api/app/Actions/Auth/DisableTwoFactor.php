<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Désactive la 2FA. L'autorisation (rôle qui ne l'exige pas) et la preuve du mot de passe
 * sont vérifiées en amont par DisableTwoFactorRequest.
 */
class DisableTwoFactor
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_timestep' => null,
            ])->save();

            $this->audit->record('auth.two_factor.disabled', target: $user, actor: $user);
        });
    }
}
