import type { components } from "@/lib/api/schema";

export type Role = components["schemas"]["RoleResource"];
export type Permission = components["schemas"]["Permission"];

/** Brouillon de la matrice : rôle → ensemble de permissions (Set : appartenance en O(1)). */
export type Matrix = ReadonlyMap<string, ReadonlySet<string>>;

export function matrixFrom(roles: readonly Pick<Role, "name" | "permissions">[]): Map<string, Set<string>> {
  return new Map(roles.map((role) => [role.name, new Set(role.permissions)]));
}

/** Bascule une case de la matrice sans muter l'original (nouvelle Map, nouveau Set du rôle touché). */
export function togglePermission(matrix: Matrix, role: string, permission: string): Map<string, Set<string>> {
  const next = new Map([...matrix].map(([name, set]) => [name, new Set(set)]));
  const set = next.get(role) ?? new Set<string>();

  if (set.has(permission)) set.delete(permission);
  else set.add(permission);
  next.set(role, set);

  return next;
}

export type RoleChange = { role: string; added: string[]; removed: string[] };

/** Différences entre l'état enregistré et le brouillon, rôle par rôle (rôles inchangés exclus). */
export function matrixChanges(saved: Matrix, draft: Matrix): RoleChange[] {
  const changes: RoleChange[] = [];

  for (const [role, permissions] of draft) {
    const before = saved.get(role) ?? new Set<string>();
    const added = [...permissions].filter((p) => !before.has(p)).sort();
    const removed = [...before].filter((p) => !permissions.has(p)).sort();

    if (added.length > 0 || removed.length > 0) changes.push({ role, added, removed });
  }

  return changes;
}
