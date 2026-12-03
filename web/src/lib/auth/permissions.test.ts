import { describe, expect, it } from "vitest";

import { can, needsTwoFactorEnrollment, roleLabel } from "./permissions";

describe("can", () => {
  it("autorise une permission présente et refuse une permission absente", () => {
    const user = { permissions: ["users.view", "audit.view"] };

    expect(can(user, "users.view")).toBe(true);
    expect(can(user, "roles.manage")).toBe(false);
  });

  it("refuse tout sans utilisateur", () => {
    expect(can(null, "users.view")).toBe(false);
    expect(can(undefined, "users.view")).toBe(false);
  });

  it("suit un nouveau profil (nouvelle référence) après un changement de droits", () => {
    const before = { permissions: ["users.view"] };
    const after = { permissions: [] as string[] };

    expect(can(before, "users.view")).toBe(true);
    expect(can(after, "users.view")).toBe(false);
  });
});

describe("profil", () => {
  it("traduit le rôle principal", () => {
    expect(roleLabel({ roles: ["supervisor"] })).toBe("Superviseur");
    expect(roleLabel({ roles: [] })).toBe("Sans rôle");
  });

  it("exige l'enrôlement 2FA seulement si elle est requise et inactive", () => {
    expect(
      needsTwoFactorEnrollment({ two_factor: { required: true, enabled: false, recovery_codes_remaining: 8 } }),
    ).toBe(true);
    expect(
      needsTwoFactorEnrollment({ two_factor: { required: true, enabled: true, recovery_codes_remaining: 8 } }),
    ).toBe(false);
    expect(
      needsTwoFactorEnrollment({ two_factor: { required: false, enabled: false, recovery_codes_remaining: 8 } }),
    ).toBe(false);
  });
});
