import { describe, expect, it } from "vitest";

import { categoriesForTeam, needsSubcategory } from "./categories";
import type { TicketCategory } from "./model";

const SUPPORT = "01jtsupport000000000000000";
const BILLING = "01jtbilling000000000000000";

type Child = TicketCategory["children"][number];
const child = (name: string, teams: string[] = []): Child => ({ id: name, name, selectable: true, teams });
const root = (name: string, teams: string[], children: Child[] = []): TicketCategory => ({
  id: name,
  name,
  selectable: true,
  teams,
  children,
});

const TREE: TicketCategory[] = [
  root("Internet", [SUPPORT]),
  root("Facture", [BILLING]),
  root("Autre", []),
  root("Réseau", [BILLING], [child("Lenteur", [BILLING]), child("Fibre", [SUPPORT])]),
];

describe("catégories proposées pour une équipe (superviseur qui oriente)", () => {
  it("sans équipe choisie : l'arbre tel que l'API l'a filtré", () => {
    expect(categoriesForTeam(TREE, null)).toBe(TREE);
  });

  it("garde les catégories de l'équipe et celles ouvertes à toutes", () => {
    expect(categoriesForTeam(TREE, SUPPORT).map((c) => c.name)).toEqual(["Internet", "Autre", "Réseau"]);
  });

  it("un parent d'une autre équipe ne reste qu'en regroupement non sélectionnable", () => {
    const network = categoriesForTeam(TREE, SUPPORT).find((c) => c.name === "Réseau");

    expect(network?.selectable).toBe(false);
    expect(network?.children.map((c) => c.name)).toEqual(["Fibre"]);
  });

  it("respecte une catégorie déjà marquée non sélectionnable par l'API", () => {
    const tree = [{ ...root("Réseau", [], [child("Fibre")]), selectable: false }];

    expect(categoriesForTeam(tree, SUPPORT)[0]?.selectable).toBe(false);
  });
});

describe("sous-catégorie obligatoire", () => {
  it("seulement quand la catégorie choisie n'est qu'un regroupement", () => {
    expect(needsSubcategory({ ...root("Réseau", []), selectable: false })).toBe(true);
    expect(needsSubcategory(root("Internet", []))).toBe(false);
    expect(needsSubcategory(undefined)).toBe(false);
  });
});
