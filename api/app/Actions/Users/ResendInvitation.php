<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Notifications\UserInvitationNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Users\InvitationTokenIssuer;
use Illuminate\Support\Facades\DB;

/**
 * Renvoie une invitation : l'ancien lien devient immédiatement inutilisable.
 */
class ResendInvitation
{
    public function __construct(
        private readonly InvitationTokenIssuer $tokens,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user): void {
            // Verrou sur l'utilisateur : deux renvois simultanés sont sérialisés (l'index unique
            // partiel « une invitation en attente » ne voit jamais deux insertions concurrentes),
            // et une acceptation en cours est vue avant de réémettre.
            /** @var User $locked */
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            abort_unless($locked->hasPendingInvitation(), 409, 'Ce compte est déjà activé.');

            $invitation = $this->tokens->issue($locked, $actor);

            $this->audit->record('user.invitation.resent', target: $user, actor: $actor);

            $user->notify(new UserInvitationNotification($invitation['token'], $invitation['expires_at'], $invitation['id']));
        }, attempts: 3);
    }
}
