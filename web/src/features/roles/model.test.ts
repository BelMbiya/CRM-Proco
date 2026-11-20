import { describe, expect, it } from "vitest";

import { matrixChanges, matrixFrom, togglePermission } from "./model";

const roles = [
  { name: "agent", permissions: ["tickets.view", "tickets.create"] },
  { name: "quality", permissions: ["tickets.view"] },
];

describe("matrice des rôles", () => {
  it("bascule une permission sans muter l'état enregistré", () => {
    const saved = matrixFrom(roles);
    const draft = togglePermission(saved, "agent", "tickets.export");

    expect(draft.get("agent")?.has("tickets.export")).toBe(true);
    expect(saved.get("agent")?.has("tickets.export")).toBe(false);
    expect(togglePermission(draft, "agent", "tickets.export").get("agent")?.has("tickets.export")).toBe(false);
  });

  it("liste les ajouts et retraits par rôle, et ignore les rôles inchangés", () => {
    const saved = matrixFrom(roles);
    let draft = togglePermission(saved, "agent", "tickets.export");
    draft = togglePermission(draft, "agent", "tickets.create");

    expect(matrixChanges(saved, draft)).toEqual([
      { role: "agent", added: ["tickets.export"], removed: ["tickets.create"] },
    ]);
  });

  it("revenir à l'état initial annule la modification", () => {
    const saved = matrixFrom(roles);
    const draft = togglePermission(togglePermission(saved, "quality", "x"), "quality", "x");

    expect(matrixChanges(saved, draft)).toEqual([]);
  });
});
