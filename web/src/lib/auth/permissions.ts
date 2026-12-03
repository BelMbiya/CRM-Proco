import type { components } from "@/lib/api/schema";

export type CurrentUser = components["schemas"]["CurrentUserResource"];

/**
 * Permissions connues du front (miroir de App\Enums\Permission côté API).
 * Elles ne servent qu'à adapter l'interface : l'API refuse indépendamment (403).
 */
export const PERMISSIONS = [
  "users.view",
  "users.create",
  "users.update",
  "users.deactivate",
  "users.sessions-revoke",
  "roles.view",
  "roles.manage",
  "audit.view",
  "settings.view",
  "settings.manage",
  "customers.view",
  "customers.create",
  "customers.update",
  "tickets.view",
  "tickets.view-all",
  "tickets.create",
  "tickets.comment",
  "tickets.transition",
  "tickets.assign",
  "tickets.export",
  "categories.manage",
  "teams.manage",
  "campaigns.view",
  "campaigns.manage",
  "campaigns.call",
  "campaigns.export",
] as const;

export type Permission = (typeof PERMISSIONS)[number];

/**
 * Index des permissions par profil : un Set (recherche O(1)) construit une seule fois par objet
 * profil. La WeakMap ne retient pas le profil en mémoire : quand TanStack Query le remplace
 * (nouvelle version de /auth/me), l'ancien index est libéré automatiquement.
 */
const permissionIndex = new WeakMap<object, ReadonlySet<string>>();

function permissionsOf(user: Pick<CurrentUser, "permissions">): ReadonlySet<string> {
  let index = permissionIndex.get(user);

  if (!index) {
    index = new Set(user.permissions);
    permissionIndex.set(user, index);
  }

  return index;
}

export function can(user: Pick<CurrentUser, "permissions"> | null | undefined, permission: Permission): boolean {
  return user ? permissionsOf(user).has(permission) : false;
}

export const ROLE_LABELS: Record<string, string> = {
  "super-admin": "Super administrateur",
  admin: "Administrateur",
  supervisor: "Superviseur",
  agent: "Agent",
  quality: "Qualité",
};

export function roleLabel(user: Pick<CurrentUser, "roles">): string {
  const role = user.roles[0];

  return role ? (ROLE_LABELS[role] ?? role) : "Sans rôle";
}

export function needsTwoFactorEnrollment(user: Pick<CurrentUser, "two_factor">): boolean {
  return user.two_factor.required && !user.two_factor.enabled;
}
