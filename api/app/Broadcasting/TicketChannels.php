<?php

namespace App\Broadcasting;

use App\Enums\Permission;
use App\Models\Team;
use App\Models\User;

/**
 * Autorisation des canaux temps réel. MÊMES règles que l'API (TicketVisibility, permissions) :
 * un canal ne révèle jamais l'existence d'un ticket que l'API refuserait de montrer.
 * Fonctions pures et testées ; routes/channels.php ne fait que les brancher.
 */
final class TicketChannels
{
    /** Notifications et tickets personnels : uniquement le titulaire, compte actif. */
    public static function user(User $user, string $ulid): bool
    {
        return $user->is_active && $user->ulid === strtolower($ulid);
    }

    /** File d'une équipe : ses membres, et les profils qui voient tous les tickets. */
    public static function team(User $user, string $ulid): bool
    {
        if (! $user->is_active || ! $user->hasPermissionTo(Permission::TicketsView->value)) {
            return false;
        }

        if ($user->hasPermissionTo(Permission::TicketsViewAll->value)) {
            return true;
        }

        return $user->team_id !== null
            && Team::query()->whereKey($user->team_id)->where('ulid', strtolower($ulid))->exists();
    }

    /** Toutes les files (qualité, direction) : uniquement avec tickets.view-all. */
    public static function all(User $user): bool
    {
        return $user->is_active && $user->hasPermissionTo(Permission::TicketsViewAll->value);
    }
}
