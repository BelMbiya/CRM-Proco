<?php

namespace App\Http\Resources\User;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Profil de l'utilisateur connecté. Les permissions servent à adapter l'interface ;
 * l'API reste seule juge de chaque action.
 *
 * @mixin User
 */
class CurrentUserResource extends JsonResource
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
            'permissions' => $this->permissionNames(),
            /** Mot de passe temporaire : seul le formulaire de changement est accessible. */
            'must_change_password' => $this->must_change_password,
            'two_factor' => [
                'enabled' => $this->hasTwoFactorEnabled(),
                'required' => $this->requiresTwoFactor(),
                // Nombre seulement : les codes eux-mêmes ne sont jamais renvoyés après leur génération.
                'recovery_codes_remaining' => count($this->two_factor_recovery_codes ?? []),
            ],
            // Équipe : abonnement temps réel à sa file (canal teams.{id}).
            'team' => $this->team_id === null ? null : ['id' => (string) $this->team?->ulid, 'name' => (string) $this->team?->name],
            'notification_preferences' => ['sla_email' => $this->prefers('sla_email')],
            'last_login_at' => $this->last_login_at?->toIso8601String(),
        ];
    }
}
