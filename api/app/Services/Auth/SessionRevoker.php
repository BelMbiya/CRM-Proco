<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Database\ConnectionInterface;

/**
 * Révoque les sessions stockées d'un utilisateur.
 *
 * Deux protections complémentaires :
 *  1. suppression immédiate des sessions en base (driver `database`) ;
 *  2. Sanctum AuthenticateSession compare l'empreinte du mot de passe à chaque requête :
 *     toute session ouverte avec l'ancien mot de passe est rejetée, quel que soit le driver.
 */
class SessionRevoker
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function revokeOthers(User $user, ?string $currentSessionId): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        return $this->db->table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($currentSessionId !== null, fn ($q) => $q->where('id', '!=', $currentSessionId))
            ->delete();
    }

    public function revokeAll(User $user): int
    {
        return $this->revokeOthers($user, null);
    }
}
