<?php

namespace App\Services\Users;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Émet un jeton d'invitation : seule son empreinte SHA-256 est stockée.
 * Émettre un nouveau jeton invalide tous les jetons précédents non utilisés.
 */
class InvitationTokenIssuer
{
    /**
     * @return array{id: int, token: string, expires_at: Carbon}
     */
    public function issue(User $user, ?User $invitedBy): array
    {
        $token = Str::random(64);
        $expiresAt = now()->addHours((int) config('crm.invitations.ttl_hours'));

        UserInvitation::query()->where('user_id', $user->getKey())->whereNull('accepted_at')->delete();

        $invitation = UserInvitation::query()->create([
            'user_id' => $user->getKey(),
            'invited_by' => $invitedBy?->getKey(),
            'token_hash' => self::hash($token),
            'expires_at' => $expiresAt,
        ]);

        return ['id' => $invitation->id, 'token' => $token, 'expires_at' => $expiresAt];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
