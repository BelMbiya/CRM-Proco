import { describe, expect, it } from "vitest";

import { type EnrollmentState, initialEnrollmentState, transition } from "./two-factor-enrollment-machine";

const setup = { secret: "ABCD", otpauth_url: "otpauth://totp/x", qr_svg: "<svg/>" };
const codes = ["aaaaa-11111", "bbbbb-22222"];

describe("machine d'activation 2FA", () => {
  it("démarre à l'introduction", () => {
    expect(initialEnrollmentState).toEqual({ step: "intro", starting: false });
  });

  it("parcourt intro → scan → codes de récupération → terminé", () => {
    let state: EnrollmentState = initialEnrollmentState;

    state = transition(state, { type: "START" });
    expect(state).toEqual({ step: "intro", starting: true });

    state = transition(state, { type: "STARTED", setup });
    expect(state).toEqual({ step: "scan", setup, code: "", verifying: false, error: null });

    state = transition(state, { type: "CODE_CHANGED", code: "123456" });
    state = transition(state, { type: "VERIFY" });
    expect(state).toMatchObject({ step: "scan", verifying: true });

    state = transition(state, { type: "VERIFIED", recoveryCodes: codes });
    expect(state).toEqual({ step: "recovery", recoveryCodes: codes, acknowledged: false });

    state = transition(state, { type: "ACKNOWLEDGE", value: true });
    state = transition(state, { type: "FINISH" });
    expect(state).toEqual({ step: "done" });
  });

  it("revient à l'introduction si le démarrage échoue", () => {
    const state = transition({ step: "intro", starting: true }, { type: "START_FAILED" });

    expect(state).toEqual({ step: "intro", starting: false });
  });

  it("vide le code et affiche l'erreur si la vérification échoue", () => {
    const scanning: EnrollmentState = { step: "scan", setup, code: "000000", verifying: true, error: null };

    expect(transition(scanning, { type: "VERIFY_FAILED", error: "Code invalide." })).toEqual({
      step: "scan",
      setup,
      code: "",
      verifying: false,
      error: "Code invalide.",
    });
  });

  it("efface l'erreur dès que l'utilisateur ressaisit", () => {
    const failed: EnrollmentState = { step: "scan", setup, code: "", verifying: false, error: "Code invalide." };

    expect(transition(failed, { type: "CODE_CHANGED", code: "1" })).toMatchObject({ error: null, code: "1" });
  });

  it("🛡️ ignore la vérification d'un code incomplet ou déjà en cours", () => {
    const incomplete: EnrollmentState = { step: "scan", setup, code: "123", verifying: false, error: null };
    const verifying: EnrollmentState = { step: "scan", setup, code: "123456", verifying: true, error: null };

    expect(transition(incomplete, { type: "VERIFY" })).toBe(incomplete);
    expect(transition(verifying, { type: "VERIFY" })).toBe(verifying);
  });

  it("🛡️ interdit de terminer sans avoir confirmé l'enregistrement des codes", () => {
    const recovery: EnrollmentState = { step: "recovery", recoveryCodes: codes, acknowledged: false };

    expect(transition(recovery, { type: "FINISH" })).toBe(recovery);
  });

  it("🛡️ ignore tout événement qui n'a pas de sens dans l'état courant", () => {
    const intro = initialEnrollmentState;

    expect(transition(intro, { type: "VERIFIED", recoveryCodes: codes })).toBe(intro);
    expect(transition(intro, { type: "FINISH" })).toBe(intro);
    expect(transition({ step: "done" }, { type: "START" })).toEqual({ step: "done" });
  });

  it("🛡️ ignore un double démarrage (double clic)", () => {
    const starting: EnrollmentState = { step: "intro", starting: true };

    expect(transition(starting, { type: "START" })).toBe(starting);
  });
});
