import { describe, expect, it } from "vitest";

import { assignableRoles, outranksOrEquals, userStatus } from "./model";

describe("hiérarchie des rôles", () => {
  it("propose à un admin tous les rôles sauf super admin", () => {
    expect(assignableRoles({ roles: ["admin"] })).toEqual(["admin", "supervisor", "quality", "agent"]);
  });

  it("propose tout au super admin", () => {
    expect(assignableRoles({ roles: ["super-admin"] })[0]).toBe("super-admin");
  });

  it("ne propose rien sans rôle", () => {
    expect(assignableRoles({ roles: [] })).toEqual([]);
  });

  it("compare les rangs de l'acteur et de la cible", () => {
    expect(outranksOrEquals({ roles: ["admin"] }, { roles: ["agent"] })).toBe(true);
    expect(outranksOrEquals({ roles: ["admin"] }, { roles: ["admin"] })).toBe(true);
    expect(outranksOrEquals({ roles: ["admin"] }, { roles: ["super-admin"] })).toBe(false);
  });
});

describe("statut d'un utilisateur", () => {
  it.each([
    [{ is_active: true, invitation_pending: false }, "active"],
    [{ is_active: true, invitation_pending: true }, "invited"],
    [{ is_active: false, invitation_pending: false }, "inactive"],
    [{ is_active: false, invitation_pending: true }, "inactive"],
    [{ is_active: true, invitation_pending: false, must_change_password: true }, "invited"],
    [{ is_active: false, invitation_pending: false, must_change_password: true }, "inactive"],
  ] as const)("%o → %s", (user, expected) => {
    expect(userStatus(user)).toBe(expected);
  });
});
