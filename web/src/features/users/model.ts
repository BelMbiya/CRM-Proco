import type { components } from "@/lib/api/schema";
import { type CurrentUser, ROLE_LABELS } from "@/lib/auth/permissions";

import type { UserRoleFilter, UserStatusFilter } from "./filters";

export type ManagedUser = components["schemas"]["UserResource"];

/**
 * Rang hiérarchique des rôles (miroir de App\Enums\Role::rank). Sert uniquement à ne proposer
 * dans l'interface que les rôles attribuables ; l'API refuse indépendamment (403).
 */
export const ROLE_RANKS: Record<UserRoleFilter, number> = {
  "super-admin": 100,
  admin: 80,
  supervisor: 60,
  quality: 40,
  agent: 20,
};

export function highestRank(roles: readonly string[]): number {
  return roles.reduce((max, role) => Math.max(max, ROLE_RANKS[role as UserRoleFilter] ?? 0), 0);
}

/** Rôles qu'un acteur peut attribuer : rang inférieur ou égal au sien, du plus élevé au plus bas. */
export function assignableRoles(actor: Pick<CurrentUser, "roles">): UserRoleFilter[] {
  const rank = highestRank(actor.roles);

  return (Object.keys(ROLE_RANKS) as UserRoleFilter[])
    .filter((role) => ROLE_RANKS[role] <= rank)
    .sort((a, b) => ROLE_RANKS[b] - ROLE_RANKS[a]);
}

/** L'acteur peut-il agir sur ce compte (pas un rang supérieur au sien) ? */
export function outranksOrEquals(actor: Pick<CurrentUser, "roles">, target: Pick<ManagedUser, "roles">): boolean {
  return highestRank(actor.roles) >= highestRank(target.roles);
}

/** Statut affiché, dérivé d'un seul endroit (cohérent avec le filtre de l'API). */
export function userStatus(user: Pick<ManagedUser, "is_active" | "invitation_pending">): UserStatusFilter {
  if (!user.is_active) return "inactive";

  return user.invitation_pending ? "invited" : "active";
}

export const STATUS_LABELS: Record<UserStatusFilter, string> = {
  active: "Actif",
  inactive: "Désactivé",
  invited: "Invitation en attente",
};

export function roleName(role: string | undefined): string {
  return role ? (ROLE_LABELS[role] ?? role) : "Sans rôle";
}
