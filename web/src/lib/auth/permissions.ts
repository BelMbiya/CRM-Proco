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
  "system.monitor",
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

/** Chemins imposés tant que le compte n'est pas en règle (l'API bloque de toute façon). */
export const INITIAL_PASSWORD_PATH = "/securite/premier-mot-de-passe";
export const ENROLLMENT_PATH = "/securite/double-authentification";

/**
 * Où conduire un utilisateur connecté qui n'est pas en règle : choisir son mot de passe d'abord,
 * activer la double authentification ensuite. null : rien à faire.
 */
export function requiredSetupPath(user: Pick<CurrentUser, "two_factor" | "must_change_password">): string | null {
  if (user.must_change_password) return INITIAL_PASSWORD_PATH;
  if (needsTwoFactorEnrollment(user)) return ENROLLMENT_PATH;
  return null;
}
