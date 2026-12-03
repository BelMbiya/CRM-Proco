import { describe, expect, it } from "vitest";

import {
  answersForSubmit,
  callGuidance,
  flattenVariables,
  missingRequired,
  suggestOutcome,
  ticketSuggested,
} from "./call";
import type { Definition } from "./definition";

const definition: Definition = {
  intro: null,
  closing: null,
  questions: [
    {
      key: "consent",
      type: "single_choice",
      label: "Accord ?",
      help: null,
      required: true,
      options: [
        { key: "yes", label: "Oui", action: null },
        { key: "no", label: "Non", action: "end_call" },
        { key: "later", label: "Me rappeler", action: "callback" },
      ],
      min: null,
      max: null,
      visible_if: null,
    },
    {
      key: "reason",
      type: "single_choice",
      label: "Raison",
      help: null,
      required: true,
      options: [
        { key: "time", label: "Pas le temps", action: null },
        { key: "done", label: "J'ai participé", action: "out_of_target" },
      ],
      min: null,
      max: null,
      visible_if: { question: "consent", equals: ["yes"] },
    },
    {
      key: "concern",
      type: "single_choice",
      label: "Autre préoccupation ?",
      help: null,
      required: true,
      options: [
        { key: "oui", label: "Oui", action: "create_ticket" },
        { key: "non", label: "Non", action: null },
      ],
      min: null,
      max: null,
      visible_if: { question: "consent", equals: ["yes"] },
    },
  ],
};

describe("issue proposée selon les réponses", () => {
  it("« Non » → refus ; « Me rappeler » → rappel ; « J'ai participé » → hors cible", () => {
    expect(suggestOutcome(definition, { consent: "no" })).toBe("refused");
    expect(suggestOutcome(definition, { consent: "later" })).toBe("callback");
    expect(suggestOutcome(definition, { consent: "yes", reason: "done" })).toBe("out_of_target");
  });

  it("toutes les questions obligatoires visibles répondues → entretien abouti, sinon rien", () => {
    expect(suggestOutcome(definition, { consent: "yes", reason: "time" })).toBeNull();
    expect(suggestOutcome(definition, { consent: "yes", reason: "time", concern: "non" })).toBe("completed");
  });

  it("liste les obligatoires manquantes, en ignorant les questions masquées", () => {
    expect(missingRequired(definition, { consent: "no" })).toEqual([]);
    expect(missingRequired(definition, { consent: "yes" })).toEqual(["reason", "concern"]);
  });

  it("propose un ticket quand une réponse le demande", () => {
    expect(ticketSuggested(definition, { consent: "yes", concern: "oui" })).toBe(true);
    expect(ticketSuggested(definition, { consent: "no", concern: "oui" })).toBe(false); // masquée
  });
});

describe("envoi", () => {
  it("n'envoie que les réponses visibles et non vides", () => {
    expect(answersForSubmit(definition, { consent: "no", reason: "time", concern: "" })).toEqual({ consent: "no" });
  });
});

describe("variables du script", () => {
  it("aplatit la réponse de l'API pour le rendu du script", () => {
    expect(
      flattenVariables({
        client: { nom: "Kale", telephone: "+243 81 569 8378", langue: "Lingala" },
        agent: { nom: "Esther Lemande", prenom: "Esther" },
        campagne: { nom: "RNPS", periode: null },
        commanditaire: "Vodacom",
      }),
    ).toEqual({
      "client.nom": "Kale",
      "client.telephone": "+243 81 569 8378",
      "client.langue": "Lingala",
      "agent.nom": "Esther Lemande",
      "agent.prenom": "Esther",
      "campagne.nom": "RNPS",
      "campagne.periode": null,
      commanditaire: "Vodacom",
    });
  });
});

describe("guidage de fin d'appel (jamais d'impasse)", () => {
  it("dès la première réponse, nomme la prochaine question obligatoire manquante et son numéro", () => {
    const guidance = callGuidance(definition, { consent: "yes", reason: "time" }, null);

    expect(guidance.canFinish).toBe(false);
    expect(guidance.missing).toEqual({ key: "concern", position: 3, label: "Autre préoccupation ?" });
    expect(guidance.message).toBe("Reste 1 question obligatoire avant « Entretien abouti ».");
  });

  it("toutes les réponses données : issue proposée, on peut terminer", () => {
    const guidance = callGuidance(definition, { consent: "yes", reason: "time", concern: "non" }, null);

    expect(guidance).toMatchObject({ outcome: "completed", canFinish: true, missing: null });
    expect(guidance.message).toMatch(/Issue proposée/);
  });

  it("« Entretien abouti » choisi à la main malgré un manque : bloqué, avec la question à compléter", () => {
    const guidance = callGuidance(definition, { consent: "yes" }, "completed");

    expect(guidance.canFinish).toBe(false);
    expect(guidance.missing?.key).toBe("reason");
    expect(guidance.message).toBe("Reste 2 questions obligatoires avant « Entretien abouti ».");
  });

  it("une issue sans entretien (pas de réponse, occupé…) se termine sans répondre aux questions", () => {
    expect(callGuidance(definition, {}, "no_answer")).toMatchObject({ canFinish: true, missing: null });
    expect(callGuidance(definition, { consent: "yes" }, "refused")).toMatchObject({ canFinish: true, missing: null });
  });

  it("rien de répondu ni choisi : invite à répondre ou à choisir l'issue", () => {
    expect(callGuidance(definition, {}, null)).toMatchObject({
      canFinish: false,
      message: "Répondez aux questions, ou choisissez l'issue si le client n'a pas été joint.",
    });
  });
});

describe("pause entre deux appels enchaînés", () => {
  it("compte à rebours lisible, jamais négatif", async () => {
    const { secondsLeft, BETWEEN_CALLS_SECONDS } = await import("./call");
    const start = 1_000_000;
    const deadline = start + BETWEEN_CALLS_SECONDS * 1000;

    expect(secondsLeft(deadline, start)).toBe(5);
    expect(secondsLeft(deadline, start + 4_100)).toBe(1);
    expect(secondsLeft(deadline, start + 5_000)).toBe(0);
    expect(secondsLeft(deadline, start + 9_000)).toBe(0);
  });
});
