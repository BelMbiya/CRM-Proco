import { describe, expect, it } from "vitest";

import { parseInvitationFragment } from "./invitation";
import { passwordAcceptable, passwordChecks } from "./password";

const identity = { email: "awa.diallo@proco.test", name: "Awa Diallo" };

describe("règles de mot de passe", () => {
  it("accepte un mot de passe long, distinct de l'identité et confirmé", () => {
    const checks = passwordChecks("Correct-Horse-Battery-9", { ...identity, confirmation: "Correct-Horse-Battery-9" });

    expect(passwordAcceptable(checks)).toBe(true);
  });

  it("signale chaque règle non respectée", () => {
    const byId = (password: string, confirmation = password) =>
      Object.fromEntries(passwordChecks(password, { ...identity, confirmation }).map((c) => [c.id, c.ok]));

    expect(byId("court").length).toBe(false);
    expect(byId("mon-AWA.DIALLO-secret").identity).toBe(false);
    expect(byId("Correct-Horse-Battery-9", "autre").match).toBe(false);
  });

  it("refuse un mot de passe vide sur toutes les règles", () => {
    expect(passwordChecks("", { ...identity, confirmation: "" }).every((check) => !check.ok)).toBe(true);
  });
});

describe("lien d'invitation", () => {
  const token = "a".repeat(64);

  it("lit le jeton et l'e-mail du fragment", () => {
    expect(parseInvitationFragment(`#token=${token}&email=Awa%40Proco.test`)).toEqual({
      token,
      email: "awa@proco.test",
    });
  });

  it.each([
    "",
    "#email=awa%40proco.test",
    `#token=${token}`,
    `#token=${token}&email=pas-un-email`,
    "#token=<script>alert(1)</script>&email=awa%40proco.test",
  ])("🛡️ rejette un lien incomplet ou trafiqué : %s", (hash) => {
    expect(parseInvitationFragment(hash)).toBeNull();
  });
});
