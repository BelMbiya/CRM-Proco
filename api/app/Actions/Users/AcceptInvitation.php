<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Audit\AuditLogger;
use App\Services\Users\InvitationTokenIssuer;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Active un compte invité.
 *
 * Concurrence : utilisateur et invitation sont relus sous verrou de ligne dans la transaction,
 * donc deux soumissions simultanées du même lien n'activent le compte qu'une fois.
 * Sécurité : tous les cas d'échec renvoient la même réponse 403 (pas d'énumération).
 */
class AcceptInvitation
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(
        string $email,
        #[SensitiveParameter] string $token,
        #[SensitiveParameter] string $password,
    ): User {
        return DB::transaction(function () use ($email, $token, $password): User {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();

            $invitation = $user === null ? null : UserInvitation::query()
                ->where('user_id', $user->getKey())
                ->where('token_hash', InvitationTokenIssuer::hash($token))
                ->lockForUpdate()
                ->first();

            if ($user === null || $invitation === null || ! $invitation->isUsable()
                || ! $user->is_active || ! $user->hasPendingInvitation()) {
                throw new AccessDeniedHttpException;
            }

            $user->forceFill([
                'password' => $password,
                'password_changed_at' => now(),
                'email_verified_at' => now(),
            ])->save();

            $invitation->forceFill(['accepted_at' => now()])->save();

            $this->audit->record('user.invitation.accepted', target: $user, actor: $user);

            return $user;
        }, attempts: 3);
    }
}
