<?php

namespace App\Actions\Users;

use App\Data\Users\InviteUserData;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Users\InvitationTokenIssuer;
use Illuminate\Support\Facades\DB;

/**
 * Crée un compte sans mot de passe et envoie l'invitation.
 * Tout ou rien : compte, rôle, jeton et audit dans une seule transaction ;
 * l'e-mail part par la file après le commit.
 */
class InviteUser
{
    public function __construct(
        private readonly InvitationTokenIssuer $tokens,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, InviteUserData $data): User
    {
        return DB::transaction(function () use ($actor, $data): User {
            $user = new User;
            $user->forceFill([
                'name' => $data->name,
                'username' => $data->username,
                'email' => $data->email,
                'password' => null,
                'is_active' => true,
            ])->save();

            $user->assignRole($data->role->value);

            $invitation = $this->tokens->issue($user, $actor);

            $this->audit->record(
                'user.invited',
                target: $user,
                changes: ['after' => ['name' => $user->name, 'username' => $user->username, 'email' => $user->email, 'role' => $data->role->value]],
                actor: $actor,
            );

            $user->notify(new UserInvitationNotification($invitation['token'], $invitation['expires_at'], $invitation['id']));

            return $user;
        }, attempts: 3);
    }
}
