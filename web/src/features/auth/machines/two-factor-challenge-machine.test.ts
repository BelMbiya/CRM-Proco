import { describe, expect, it } from "vitest";

import {
  type ChallengeState,
  canSubmit,
  initialChallengeState,
  submittedPayload,
  transition,
} from "./two-factor-challenge-machine";

describe("machine de vérification 2FA à la connexion", () => {
  it("démarre en saisie du code TOTP", () => {
    expect(initialChallengeState).toEqual({
      status: "entering",
      method: "totp",
      input: "",
      fieldError: null,
      formError: null,
    });
  });

  it("soumet un code TOTP complet puis réussit", () => {
    let state = transition(initialChallengeState, { type: "INPUT_CHANGED", value: "123456" });
    expect(canSubmit(state)).toBe(true);

    state = transition(state, { type: "SUBMIT" });
    expect(state).toEqual({ status: "submitting", method: "totp", input: "123456" });
    expect(submittedPayload(state)).toEqual({ code: "123456" });

    expect(transition(state, { type: "SUCCEEDED" })).toEqual({ status: "succeeded" });
  });

  it("soumet un code de récupération nettoyé", () => {
    let state = transition(initialChallengeState, { type: "SWITCH_METHOD" });
    state = transition(state, { type: "INPUT_CHANGED", value: "  aaaaa-11111 " });
    state = transition(state, { type: "SUBMIT" });

    expect(submittedPayload(state)).toEqual({ recovery_code: "aaaaa-11111" });
  });

  it("change de méthode en vidant la saisie et les erreurs", () => {
    const failed: ChallengeState = {
      status: "entering",
      method: "totp",
      input: "12",
      fieldError: "Code invalide.",
      formError: null,
    };

    expect(transition(failed, { type: "SWITCH_METHOD" })).toEqual({
      status: "entering",
      method: "recovery",
      input: "",
      fieldError: null,
      formError: null,
    });
  });

  it("revient en saisie avec l'erreur du champ si le code est refusé", () => {
    const submitting: ChallengeState = { status: "submitting", method: "totp", input: "000000" };

    expect(transition(submitting, { type: "REJECTED", fieldError: "Code invalide." })).toEqual({
      status: "entering",
      method: "totp",
      input: "",
      fieldError: "Code invalide.",
      formError: null,
    });
  });

  it("affiche une erreur générale (trop de tentatives, réseau)", () => {
    const submitting: ChallengeState = { status: "submitting", method: "recovery", input: "x" };

    expect(transition(submitting, { type: "FAILED", formError: "Trop de tentatives." })).toMatchObject({
      status: "entering",
      method: "recovery",
      formError: "Trop de tentatives.",
    });
  });

  it("passe à l'état expiré, définitif, quand le défi a expiré", () => {
    const expired = transition({ status: "submitting", method: "totp", input: "123456" }, { type: "EXPIRED" });

    expect(expired).toEqual({ status: "expired" });
    expect(transition(expired, { type: "INPUT_CHANGED", value: "1" })).toBe(expired);
    expect(transition(expired, { type: "SUBMIT" })).toBe(expired);
  });

  it("🛡️ refuse de soumettre un code TOTP incomplet ou non numérique", () => {
    const partial = transition(initialChallengeState, { type: "INPUT_CHANGED", value: "12345" });
    const letters = transition(initialChallengeState, { type: "INPUT_CHANGED", value: "12a456" });

    expect(transition(partial, { type: "SUBMIT" })).toBe(partial);
    expect(transition(letters, { type: "SUBMIT" })).toBe(letters);
  });

  it("🛡️ ignore une double soumission et toute saisie pendant l'envoi", () => {
    const submitting: ChallengeState = { status: "submitting", method: "totp", input: "123456" };

    expect(transition(submitting, { type: "SUBMIT" })).toBe(submitting);
    expect(transition(submitting, { type: "INPUT_CHANGED", value: "9" })).toBe(submitting);
    expect(transition(submitting, { type: "SWITCH_METHOD" })).toBe(submitting);
  });

  it("🛡️ ignore une réponse tardive hors envoi", () => {
    expect(transition(initialChallengeState, { type: "SUCCEEDED" })).toBe(initialChallengeState);
  });
});
