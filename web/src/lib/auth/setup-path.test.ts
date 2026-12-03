import { describe, expect, it } from "vitest";

import { ENROLLMENT_PATH, INITIAL_PASSWORD_PATH, requiredSetupPath } from "./permissions";

const user = (mustChange: boolean, required: boolean, enabled: boolean) => ({
  must_change_password: mustChange,
  two_factor: { required, enabled, recovery_codes_remaining: 0 },
});

describe("mise en règle d'un compte connecté", () => {
  it("mot de passe temporaire d'abord, même pour un rôle qui exige la 2FA", () => {
    expect(requiredSetupPath(user(true, true, false))).toBe(INITIAL_PASSWORD_PATH);
  });

  it("puis la double authentification", () => {
    expect(requiredSetupPath(user(false, true, false))).toBe(ENROLLMENT_PATH);
  });

  it("rien à faire pour un compte en règle", () => {
    expect(requiredSetupPath(user(false, true, true))).toBeNull();
    expect(requiredSetupPath(user(false, false, false))).toBeNull();
  });
});
