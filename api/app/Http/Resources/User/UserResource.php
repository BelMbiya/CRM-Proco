<?php

namespace App\Http\Resources\User;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vue d'administration d'un utilisateur.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'username' => $this->username,
            'name' => $this->name,
            'email' => $this->email,
            'roles' => $this->getRoleNames()->values()->all(),
            'is_active' => $this->is_active,
            'invitation_pending' => $this->hasPendingInvitation(),
            // État de l'e-mail d'invitation (null pour un compte activé) : en file, envoyé ou en échec.
            'invitation' => $this->hasPendingInvitation() && $this->pendingInvitation !== null ? [
                'expires_at' => $this->pendingInvitation->expires_at->toIso8601String(),
                /** @var 'queued'|'sent'|'failed' */
                'mail_status' => $this->pendingInvitation->mail_status,
                'mailed_at' => $this->pendingInvitation->mailed_at?->toIso8601String(),
            ] : null,
            /** Mot de passe temporaire : le compte doit en choisir un à sa prochaine connexion. */
            'must_change_password' => $this->must_change_password,
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
