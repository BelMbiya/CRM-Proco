<?php

namespace App\Actions\Auth;

use App\Exceptions\Http\ProblemException;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\SessionRevoker;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Première connexion : remplace le mot de passe temporaire par celui choisi par l'utilisateur,
 * lève l'obligation et ferme ses autres sessions (la session courante reste ouverte).
 */
class SetInitialPassword
{
    public function __construct(
        private readonly SessionRevoker $sessions,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $user, #[SensitiveParameter] string $password, ?string $currentSessionId): void
    {
        DB::transaction(function () use ($user, $password, $currentSessionId): void {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            // Deux envois simultanés : le second voit l'obligation déjà levée.
            if (! $locked->must_change_password) {
                throw ProblemException::passwordChangeNotRequired();
            }

            $locked->forceFill([
                'password' => $password,
                'password_changed_at' => now(),
                'must_change_password' => false,
                'temporary_password_expires_at' => null,
            ])->save();

            // Utilisateur de la requête mis à jour : la session courante enregistre l'empreinte du
            // NOUVEAU mot de passe (sinon elle serait rejetée à la requête suivante).
            $user->setRawAttributes($locked->getAttributes(), true);

            $revoked = $this->sessions->revokeOthers($locked, $currentSessionId);

            $this->audit->record('auth.password.initial-set', target: $locked, metadata: ['revoked_sessions' => $revoked], actor: $locked);
        });
    }
}
