import type { components } from "@/lib/api/schema";

export type AdminCategory = components["schemas"]["AdminCategoryResource"];
export type AdminTeam = components["schemas"]["AdminTeamResource"];

/**
 * Déplace l'élément `index` de `delta` positions (−1 = monter, +1 = descendre).
 * Renvoie la même liste si le déplacement sort des bornes (bouton désactivé côté écran).
 */
export function moveItem<T>(items: readonly T[], index: number, delta: -1 | 1): T[] {
  const target = index + delta;

  if (index < 0 || index >= items.length || target < 0 || target >= items.length) return [...items];

  const next = [...items];
  [next[index], next[target]] = [next[target]!, next[index]!];

  return next;
}

/** Une catégorie se supprime seulement si elle n'a jamais servi et n'a pas de sous-catégorie. */
export function isDeletable(category: Pick<AdminCategory, "tickets_count" | "children">): boolean {
  return category.tickets_count === 0 && (category.children?.length ?? 0) === 0;
}

/** Nombre total de tickets d'une catégorie racine (elle-même + ses sous-catégories). */
export function totalTickets(category: Pick<AdminCategory, "tickets_count" | "children">): number {
  return category.tickets_count + (category.children ?? []).reduce((sum, child) => sum + child.tickets_count, 0);
}

/** Bascule un identifiant dans une sélection (Set immuable : nouvelle instance à chaque changement). */
export function toggleInSet(selection: ReadonlySet<string>, id: string): Set<string> {
  const next = new Set(selection);

  if (next.has(id)) next.delete(id);
  else next.add(id);

  return next;
}

export type CategoryScope = { kind: "own" | "inherited" | "all"; label: string };

/**
 * Portée d'une catégorie (US-3.1), même règle que l'API : rattachement propre, sinon celui du
 * parent, sinon ouverte à toutes les équipes.
 */
export function categoryScope(
  category: { teams: { name: string }[] },
  parent: { teams: { name: string }[] } | null,
): CategoryScope {
  const summarize = (teams: { name: string }[]) =>
    teams.length <= 2
      ? teams.map((team) => team.name).join(", ")
      : `${teams
          .slice(0, 2)
          .map((team) => team.name)
          .join(", ")} +${teams.length - 2}`;

  if (category.teams.length > 0) return { kind: "own", label: summarize(category.teams) };
  if (parent && parent.teams.length > 0) return { kind: "inherited", label: summarize(parent.teams) };
  return { kind: "all", label: "Toutes les équipes" };
}
