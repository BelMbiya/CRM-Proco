import type { TicketCategory } from "./model";

/**
 * Catégories proposées à la saisie pour une équipe cible (US-3.1, « choix filtré »).
 *
 * L'API renvoie déjà l'arbre filtré pour un agent. Pour qui oriente un ticket (superviseur),
 * elle renvoie tout l'arbre avec les équipes effectives de chaque nœud (`teams`, vide = toutes) :
 * ce filtre applique la même règle selon l'équipe choisie. L'API revalide de toute façon (422).
 */
export function categoriesForTeam(tree: TicketCategory[], teamId: string | null): TicketCategory[] {
  if (teamId === null) return tree;

  const allowed = (node: { selectable: boolean; teams: string[] }) =>
    node.selectable && (node.teams.length === 0 || node.teams.includes(teamId));

  return tree.flatMap((category) => {
    const children = category.children.filter(allowed);
    const selectable = allowed(category);

    return selectable || children.length > 0 ? [{ ...category, selectable, children }] : [];
  });
}

/** Une catégorie qui n'est qu'un regroupement impose de choisir une sous-catégorie. */
export function needsSubcategory(category: TicketCategory | undefined): boolean {
  return category !== undefined && !category.selectable;
}
