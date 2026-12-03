import { describe, expect, it } from "vitest";

import {
  type Definition,
  addOption,
  addTemplate,
  duplicateQuestion,
  parseOptionLines,
  quickAdd,
  setOptionsFromLines,
  summarize,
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
  linkToProfile,
  profileLinkIncomplete,
  setOptionProfileValue,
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

describe("composition rapide", () => {
  const empty: Definition = { intro: null, closing: null, questions: [] };

  it("un modèle ajoute une question complète, choix et effets compris", () => {
    const next = addTemplate(empty, "consent");

    expect(next.questions[0]).toMatchObject({
      type: "single_choice",
      required: true,
      options: [
        { label: "Oui", action: null },
        { label: "Non", action: "end_call" },
        { label: "Me rappeler", action: "callback" },
      ],
    });
  });

  it("le modèle « autre préoccupation » ajoute la précision conditionnelle liée", () => {
    const next = addTemplate(empty, "other_concern");

    expect(next.questions.map((q) => q.type)).toEqual(["single_choice", "long_text"]);
    expect(next.questions[0]?.options.find((o) => o.label === "Oui")?.action).toBe("create_ticket");
    expect(next.questions[1]?.visible_if).toEqual({ question: next.questions[0]?.key, equals: ["oui"] });
  });

  it("deux fois le même modèle : clés distinctes, condition toujours valide", () => {
    const twice = addTemplate(addTemplate(empty, "other_concern"), "other_concern");
    const keys = twice.questions.map((q) => q.key);

    expect(new Set(keys).size).toBe(4);
    expect(twice.questions[3]?.visible_if?.question).toBe(twice.questions[2]?.key);
  });

  it("ajout express : la question tapée, du type choisi, à la fin", () => {
    const next = quickAdd(empty, "  Quelle est votre ville ?  ", "short_text");

    expect(next.questions[0]).toMatchObject({
      label: "Quelle est votre ville ?",
      type: "short_text",
      key: "quelle_est_votre_ville",
    });
    expect(quickAdd(empty, "   ", "short_text")).toBe(empty);
  });

  it("colle une liste de choix depuis Forms ou Excel (puces, numéros, doublons, lignes vides)", () => {
    expect(
      parseOptionLines(
        "○ Je n'avais pas le temps\n\n- Le sondage était trop long\n3. Je n'étais pas intéressé(e)\nJe n'avais pas le temps\n• a) Autre",
      ),
    ).toEqual(["Je n'avais pas le temps", "Le sondage était trop long", "Je n'étais pas intéressé(e)", "Autre"]);
  });

  it("remplacer les choix par une liste collée garde clés et effets des choix conservés", () => {
    const next = setOptionsFromLines(base, 0, ["Oui", "Non", "Plus tard"]);

    expect(next.questions[0]?.options).toEqual([
      { key: "yes", label: "Oui", action: null },
      { key: "no", label: "Non", action: "end_call" },
      { key: "plus_tard", label: "Plus tard", action: null },
    ]);
  });

  it("duplique une question juste en dessous, avec une nouvelle clé", () => {
    const next = duplicateQuestion(base, 0);

    expect(next.questions).toHaveLength(3);
    expect(next.questions[1]).toMatchObject({ label: base.questions[0]?.label, options: base.questions[0]?.options });
    expect(next.questions[1]?.key).not.toBe("consent");
  });

  it("résume une question repliée en une ligne", () => {
    expect(summarize(base.questions[0]!)).toBe("Choix unique · 2 choix · 1 effet · obligatoire");
    expect(summarize(base.questions[1]!)).toBe("Texte long · conditionnelle");
  });
});

describe("choix ajouté au clavier", () => {
  it("un choix vide reçoit une clé stable lisible", () => {
    const next = addOption(base, 0, "");
    expect(next.questions[0]?.options.at(-1)).toEqual({ key: "choix_3", label: "", action: null });
  });
});

describe("question liée à la fiche client (US-3.9)", () => {
  const LANGUAGES = [
    { code: "fr", label: "Français" },
    { code: "ln", label: "Lingala" },
    { code: "sw", label: "Swahili" },
  ];
  const blankDefinition: Definition = { intro: null, closing: null, questions: [] };
  const withLanguage = () => quickAdd(blankDefinition, "Quelle langue ?", "single_choice");
  const asLanguages = (definition: Definition) =>
    setOptionsFromLines(definition, 0, ["Français", "Lingala", "Swahili", "Autre"]);

  it("le modèle « Langue » arrive déjà lié : chaque langue porte son code, rien à régler", () => {
    const next = addTemplate(blankDefinition, "language");

    expect(next.questions[0]?.profile_field).toBe("preferred_language");
    expect(next.questions[0]?.options.map((o) => o.profile_value)).toEqual(["fr", "ln", "sw"]);
    expect(summarize(next.questions[0]!)).toBe("Choix unique · 3 choix · → fiche : langue préférée · obligatoire");
  });

  it("lier une question existante reconnaît les langues d'après les libellés (« Autre » n'enregistre rien)", () => {
    const linked = linkToProfile(asLanguages(withLanguage()), 0, "preferred_language", LANGUAGES);

    expect(linked.questions[0]?.options.map((o) => o.profile_value)).toEqual(["fr", "ln", "sw", null]);
    expect(profileLinkIncomplete(linked.questions[0]!)).toBe(false);
  });

  it("délier efface toutes les valeurs", () => {
    const linked = linkToProfile(asLanguages(withLanguage()), 0, "preferred_language", LANGUAGES);
    const unlinked = linkToProfile(linked, 0, null, LANGUAGES);

    expect(unlinked.questions[0]?.profile_field).toBeNull();
    expect(unlinked.questions[0]?.options.every((o) => o.profile_value === null)).toBe(true);
  });

  it("une seule question par champ : un second modèle « Langue » ou une copie arrive sans liaison", () => {
    const once = addTemplate(blankDefinition, "language");
    const twice = addTemplate(once, "language");
    const copied = duplicateQuestion(once, 0);

    expect(twice.questions.map((q) => q.profile_field ?? null)).toEqual(["preferred_language", null]);
    expect(copied.questions.map((q) => q.profile_field ?? null)).toEqual(["preferred_language", null]);
    expect(linkToProfile(twice, 1, "preferred_language", LANGUAGES)).toBe(twice);
  });

  it("seul un choix unique peut être lié ; changer de type retire la liaison", () => {
    const multiple = quickAdd(blankDefinition, "Langues parlées ?", "multiple_choice");
    expect(linkToProfile(multiple, 0, "preferred_language", LANGUAGES)).toBe(multiple);

    const linked = addTemplate(blankDefinition, "language");
    const retyped = updateQuestion(linked, 0, { type: "multiple_choice" });
    expect(retyped.questions[0]?.profile_field).toBeNull();
    expect(retyped.questions[0]?.options.every((o) => o.profile_value === null)).toBe(true);
  });

  it("valeur d'un choix réglée à la main ; une liaison sans aucune valeur est signalée", () => {
    const linked = linkToProfile(
      setOptionsFromLines(withLanguage(), 0, ["Tshiluba", "Kikongo"]),
      0,
      "preferred_language",
      LANGUAGES,
    );
    expect(profileLinkIncomplete(linked.questions[0]!)).toBe(true);

    const fixed = setOptionProfileValue(linked, 0, 1, "kg");
    expect(fixed.questions[0]?.options.map((o) => o.profile_value)).toEqual([null, "kg"]);
    expect(profileLinkIncomplete(fixed.questions[0]!)).toBe(false);
  });

  it("recoller la liste des choix garde la valeur des choix conservés", () => {
    const linked = addTemplate(blankDefinition, "language");
    const pasted = setOptionsFromLines(linked, 0, ["Français", "Lingala", "Kikongo"]);

    expect(pasted.questions[0]?.options.map((o) => o.profile_value)).toEqual(["fr", "ln", null]);
  });
});
