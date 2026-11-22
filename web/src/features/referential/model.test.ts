import { describe, expect, it } from "vitest";

import { categoryScope, isDeletable, moveItem, toggleInSet, totalTickets } from "./model";

describe("moveItem", () => {
  it("monte et descend un élément", () => {
    expect(moveItem(["a", "b", "c"], 1, -1)).toEqual(["b", "a", "c"]);
    expect(moveItem(["a", "b", "c"], 1, 1)).toEqual(["a", "c", "b"]);
  });

  it("ne sort jamais des bornes et ne modifie pas l'original", () => {
    const original = ["a", "b"];

    expect(moveItem(original, 0, -1)).toEqual(["a", "b"]);
    expect(moveItem(original, 1, 1)).toEqual(["a", "b"]);
    expect(moveItem(original, 5, 1)).toEqual(["a", "b"]);
    expect(original).toEqual(["a", "b"]);
  });
});

describe("catégories", () => {
  const leaf = { tickets_count: 0, children: [] };

  it("n'autorise la suppression que d'une catégorie inutilisée et sans enfant", () => {
    expect(isDeletable(leaf)).toBe(true);
    expect(isDeletable({ tickets_count: 2, children: [] })).toBe(false);
    expect(
      isDeletable({
        tickets_count: 0,
        children: [{ ...leaf, id: "x", name: "x", parent_id: "p", position: 0, is_active: true, teams: [] }],
      }),
    ).toBe(false);
  });

  it("additionne les tickets des sous-catégories", () => {
    expect(
      totalTickets({
        tickets_count: 1,
        children: [
          { id: "a", name: "a", parent_id: "r", position: 0, is_active: true, tickets_count: 2, teams: [] },
          { id: "b", name: "b", parent_id: "r", position: 1, is_active: true, tickets_count: 3, teams: [] },
        ],
      }),
    ).toBe(6);
  });
});

describe("toggleInSet", () => {
  it("ajoute puis retire, sans muter la sélection d'origine", () => {
    const empty = new Set<string>();
    const one = toggleInSet(empty, "a");

    expect([...one]).toEqual(["a"]);
    expect(empty.size).toBe(0);
    expect(toggleInSet(one, "a").size).toBe(0);
  });
});

describe("portée d'une catégorie (US-3.1)", () => {
  const team = (name: string) => ({ id: name, name });

  it("rattachement propre : liste les équipes (deux noms au plus, puis un compte)", () => {
    expect(categoryScope({ teams: [team("Support")] }, null)).toEqual({ kind: "own", label: "Support" });
    expect(categoryScope({ teams: [team("A"), team("B"), team("C")] }, null)).toEqual({
      kind: "own",
      label: "A, B +1",
    });
  });

  it("sous-catégorie sans rattachement : hérite de son parent", () => {
    expect(categoryScope({ teams: [] }, { teams: [team("Facturation")] })).toEqual({
      kind: "inherited",
      label: "Facturation",
    });
  });

  it("aucun rattachement nulle part : ouverte à toutes les équipes", () => {
    expect(categoryScope({ teams: [] }, { teams: [] })).toEqual({ kind: "all", label: "Toutes les équipes" });
    expect(categoryScope({ teams: [] }, null)).toEqual({ kind: "all", label: "Toutes les équipes" });
  });
});
