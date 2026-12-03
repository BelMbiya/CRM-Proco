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
export function userStatus(
  user: Pick<ManagedUser, "is_active" | "invitation_pending"> & Partial<Pick<ManagedUser, "must_change_password">>,
): UserStatusFilter {
  if (!user.is_active) return "inactive";

  // Première connexion en attente : invitation non acceptée, ou mot de passe temporaire à changer.
  return user.invitation_pending || user.must_change_password ? "invited" : "active";
}

export const STATUS_LABELS: Record<UserStatusFilter, string> = {
  active: "Actif",
  inactive: "Désactivé",
  invited: "Première connexion en attente",
};

export function roleName(role: string | undefined): string {
  return role ? (ROLE_LABELS[role] ?? role) : "Sans rôle";
}

export type InvitationDelivery = { tone: "neutral" | "success" | "warning" | "danger"; text: string };

const deliveryDate = new Intl.DateTimeFormat("fr-FR", { dateStyle: "short", timeStyle: "short" });

/**
 * État de l'e-mail d'invitation, formulé pour l'administrateur : il sait s'il doit attendre,
 * renvoyer, ou faire vérifier la configuration d'envoi.
 */
export function invitationDelivery(
  invitation: ManagedUser["invitation"],
  now: Date = new Date(),
): InvitationDelivery | null {
  if (!invitation) return null;

  const expired = new Date(invitation.expires_at).getTime() <= now.getTime();
  if (expired) return { tone: "warning", text: "Le lien a expiré sans être utilisé : renvoyez l'invitation." };

  switch (invitation.mail_status) {
    case "sent":
      return {
        tone: "success",
        text: `E-mail envoyé${invitation.mailed_at ? ` le ${deliveryDate.format(new Date(invitation.mailed_at))}` : ""}.`,
      };
    case "failed":
      return {
        tone: "danger",
        text: "L'e-mail n'a pas pu être envoyé. Faites vérifier la configuration d'envoi, puis renvoyez l'invitation.",
      };
    case "queued":
      return {
        tone: "neutral",
        text: "E-mail en file d'envoi. S'il reste dans cet état, le traitement des files est arrêté sur le serveur.",
      };
  }
}
