import { describe, expect, it } from "vitest";

import {
  type Definition,
  addOption,
  addQuestion,
  dependentsOf,
  errorsByQuestion,
  moveQuestion,
  relabelQuestion,
  removeQuestion,
  renderScript,
  slugKey,
  unknownVariables,
  updateQuestion,
  visibleQuestions,
} from "./definition";

const base: Definition = {
  intro: "Bonjour {client.nom}",
  closing: null,
  questions: [
    {
      key: "consent",
      type: "single_choice",
      label: "Pouvez-vous nous accorder quelques minutes ?",
      help: null,
      required: true,
      options: [
        { key: "yes", label: "Oui", action: null },
        { key: "no", label: "Non", action: "end_call" },
      ],
      min: null,
      max: null,
      visible_if: null,
    },
    {
      key: "details",
      type: "long_text",
      label: "Précisez",
      help: null,
      required: false,
      options: [],
      min: null,
      max: null,
      visible_if: { question: "consent", equals: ["yes"] },
    },
  ],
};

describe("clés stables", () => {
  it("dérive une clé lisible du libellé, unique et compatible avec l'API", () => {
    expect(slugKey("Nous pouvons parler en quelle langue ?", [])).toBe("nous_pouvons_parler_en_quelle_langue");
    expect(slugKey("Langue", ["langue"])).toBe("langue_2");
    expect(slugKey("   ", [])).toBe("question");
    expect(slugKey("123 Écoute", [])).toBe("q_123_ecoute");
    expect(slugKey("a".repeat(80), []).length).toBeLessThanOrEqual(40);
  });
});

describe("édition immuable", () => {
  it("ajoute une question « Oui / Non » prête à l'emploi en fin de liste", () => {
    const next = addQuestion(base, "yes_no");

    expect(next.questions).toHaveLength(3);
    expect(next.questions[2]).toMatchObject({ type: "single_choice", options: [{ label: "Oui" }, { label: "Non" }] });
    expect(base.questions).toHaveLength(2);
  });

  it("une question texte n'a pas d'options", () => {
    expect(addQuestion(base, "short_text").questions[2]?.options).toEqual([]);
  });

  it("déplace une question sans sortir des bornes", () => {
    const next = addQuestion(base, "nps");
    expect(moveQuestion(next, 2, -1).questions.map((q) => q.type)).toEqual(["single_choice", "nps", "long_text"]);
    expect(moveQuestion(next, 0, -1)).toBe(next);
  });

  it("supprimer une question retire aussi les conditions qui en dépendaient", () => {
    expect(dependentsOf(base, "consent")).toEqual(["details"]);

    const next = removeQuestion(base, 0);
    expect(next.questions).toHaveLength(1);
    expect(next.questions[0]?.visible_if).toBeNull();
  });

  it("changer le type vers du texte vide les options et les conditions qui les citaient", () => {
    const next = updateQuestion(base, 0, { type: "short_text" });

    expect(next.questions[0]?.options).toEqual([]);
    expect(next.questions[1]?.visible_if).toBeNull();
  });

  it("ajoute un choix avec une clé unique", () => {
    const next = addOption(base, 0, "Me rappeler");
    expect(next.questions[0]?.options.at(-1)).toEqual({ key: "me_rappeler", label: "Me rappeler", action: null });
  });
});

describe("script et variables", () => {
  it("remplit les variables connues, laisse lisible ce qui manque", () => {
    expect(renderScript("Bonjour {client.nom}, mon nom est {agent.prenom}.", { "agent.prenom": "Esther" })).toBe(
      "Bonjour Mr/Mme, mon nom est Esther.",
    );
  });

  it("signale les variables inconnues avant l'envoi (même règle que l'API)", () => {
    expect(unknownVariables("Bonjour {client.nom} {user.password}")).toEqual(["user.password"]);
  });
});

describe("déroulé (aperçu et appel)", () => {
  it("n'affiche une question conditionnelle que si la réponse attendue est donnée", () => {
    expect(visibleQuestions(base, {}).map((q) => q.key)).toEqual(["consent"]);
    expect(visibleQuestions(base, { consent: "yes" }).map((q) => q.key)).toEqual(["consent", "details"]);
    expect(visibleQuestions(base, { consent: ["yes"] }).map((q) => q.key)).toEqual(["consent", "details"]);
  });
});

describe("erreurs de l'API placées sous la bonne question", () => {
  it("regroupe `definition.questions.N.champ` par question", () => {
    const grouped = errorsByQuestion({
      "definition.questions.1.label": ["Requis."],
      "definition.questions.1.options.0.key": ["Doublon."],
      "definition.intro": ["Variable inconnue."],
    });

    expect(grouped.questions[1]).toEqual(["Requis.", "Doublon."]);
    expect(grouped.general).toEqual(["Variable inconnue."]);
  });
});

describe("clé qui suit le libellé (nouvelles questions seulement)", () => {
  it("renomme la clé d'une question nouvelle et les conditions qui la citent", () => {
    // Question créée dans l'éditeur : sa clé dérive de son libellé, une autre question en dépend.
    const derivedKey = slugKey(base.questions[0]?.label ?? "", ["details"]);
    const fresh: Definition = {
      ...base,
      questions: base.questions.map((q, i) =>
        i === 0 ? { ...q, key: derivedKey } : { ...q, visible_if: { question: derivedKey, equals: ["yes"] } },
      ),
    };

    const next = relabelQuestion(fresh, 0, "Acceptez-vous l'entretien ?", new Set());

    expect(next.questions[0]?.key).toBe("acceptez_vous_l_entretien");
    expect(next.questions[1]?.visible_if?.question).toBe("acceptez_vous_l_entretien");
  });

  it("garde la clé d'une question déjà publiée (exports comparables entre versions)", () => {
    const next = relabelQuestion(base, 0, "Acceptez-vous l'entretien ?", new Set(["consent"]));

    expect(next.questions[0]).toMatchObject({ key: "consent", label: "Acceptez-vous l'entretien ?" });
  });

  it("garde une clé saisie à la main (qui ne dérive pas du libellé)", () => {
    const custom = updateQuestion(base, 1, { key: "precisions_client" });
    expect(relabelQuestion(custom, 1, "Détails", new Set()).questions[1]?.key).toBe("precisions_client");
  });
});
