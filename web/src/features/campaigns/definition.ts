import type { components } from "@/lib/api/schema";

/**
 * Définition d'un questionnaire (US-3.2), type issu du contrat OpenAPI. Les fonctions ci-dessous
 * sont pures et immuables : le concepteur les compose, l'aperçu et le poste d'appel réutilisent
 * `visibleQuestions` et `renderScript` (même déroulé partout). L'API revalide tout (422).
 */
export type Definition = components["schemas"]["QuestionnaireVersionResource"]["definition"];
export type Question = Definition["questions"][number];
export type QuestionType = Question["type"];
export type Option = Question["options"][number];
export type OptionAction = NonNullable<Option["action"]>;

/** « Oui / Non » est un choix unique pré-rempli, pas un type à part (comme côté API). */
export type NewQuestionKind = QuestionType | "yes_no";

export const MAX_QUESTIONS = 50;
export const MAX_OPTIONS = 20;

export const QUESTION_KINDS: { value: NewQuestionKind; label: string; hint: string }[] = [
  { value: "single_choice", label: "Choix unique", hint: "Une seule réponse parmi une liste" },
  { value: "yes_no", label: "Oui / Non", hint: "Choix unique pré-rempli" },
  { value: "multiple_choice", label: "Choix multiples", hint: "Plusieurs réponses possibles" },
  { value: "short_text", label: "Texte court", hint: "Un nom, une référence…" },
  { value: "long_text", label: "Texte long", hint: "Commentaire libre" },
  { value: "number", label: "Nombre", hint: "Avec bornes facultatives" },
  { value: "date", label: "Date", hint: "Un jour précis" },
  { value: "nps", label: "Note de 0 à 10", hint: "Recommandation (NPS)" },
];

export const TYPE_LABELS: Record<QuestionType, string> = {
  single_choice: "Choix unique",
  multiple_choice: "Choix multiples",
  short_text: "Texte court",
  long_text: "Texte long",
  number: "Nombre",
  date: "Date",
  nps: "Note de 0 à 10",
};

export const ACTION_LABELS: Record<OptionAction, string> = {
  end_call: "Terminer l'appel",
  callback: "Planifier un rappel",
  create_ticket: "Proposer un ticket",
  out_of_target: "Contact hors cible",
};

/** Variables du script : miroir de App\Domain\Campaign\ScriptVariables (valeur affichée si absente). */
export const SCRIPT_VARIABLES: Record<string, { label: string; fallback: string }> = {
  "client.nom": { label: "Nom du client", fallback: "Mr/Mme" },
  "client.telephone": { label: "Téléphone du client", fallback: "" },
  "agent.nom": { label: "Nom de l'agent", fallback: "" },
  "agent.prenom": { label: "Prénom de l'agent", fallback: "" },
  "campagne.nom": { label: "Nom de la campagne", fallback: "" },
  "campagne.periode": { label: "Période ciblée", fallback: "" },
  commanditaire: { label: "Commanditaire", fallback: "" },
};

const VARIABLE = /\{([a-z]+(?:\.[a-z]+)?)\}/g;

export function hasOptions(type: QuestionType): boolean {
  return type === "single_choice" || type === "multiple_choice";
}

/** Clé stable (elle devient une colonne d'export) : minuscules, chiffres, « _ », 40 caractères. */
export function slugKey(label: string, existing: readonly string[]): string {
  let base = label
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "_")
    .replace(/^_+|_+$/g, "");

  if (base === "") base = "question";
  if (/^[0-9]/.test(base)) base = `q_${base}`;
  base = base.slice(0, 36).replace(/_+$/, "");

  const taken = new Set(existing);
  if (!taken.has(base)) return base;

  let index = 2;
  while (taken.has(`${base}_${index}`)) index++;
  return `${base}_${index}`;
}

function option(label: string, existing: readonly string[], action: OptionAction | null = null): Option {
  return { key: slugKey(label, existing), label, action };
}

export function addQuestion(definition: Definition, kind: NewQuestionKind): Definition {
  const type: QuestionType = kind === "yes_no" ? "single_choice" : kind;
  const label = "Nouvelle question";
  const options =
    kind === "yes_no"
      ? [option("Oui", []), option("Non", ["oui"])]
      : hasOptions(type)
        ? [option("Choix 1", []), option("Choix 2", ["choix_1"])]
        : [];

  const question: Question = {
    key: slugKey(
      label,
      definition.questions.map((q) => q.key),
    ),
    type,
    label,
    help: null,
    required: true,
    options,
    min: null,
    max: null,
    visible_if: null,
  };

  return { ...definition, questions: [...definition.questions, question] };
}

export function moveQuestion(definition: Definition, index: number, delta: -1 | 1): Definition {
  const target = index + delta;
  if (target < 0 || target >= definition.questions.length) return definition;

  const questions = [...definition.questions];
  const [moved] = questions.splice(index, 1);
  if (moved) questions.splice(target, 0, moved);

  return { ...definition, questions: dropInvalidConditions(questions) };
}

/** Questions dont l'affichage dépend de la réponse à `key` (avertissement avant suppression). */
export function dependentsOf(definition: Definition, key: string): string[] {
  return definition.questions.filter((q) => q.visible_if?.question === key).map((q) => q.key);
}

export function removeQuestion(definition: Definition, index: number): Definition {
  return { ...definition, questions: dropInvalidConditions(definition.questions.filter((_, i) => i !== index)) };
}

export function updateQuestion(definition: Definition, index: number, patch: Partial<Question>): Definition {
  const questions = definition.questions.map((question, i) => {
    if (i !== index) return question;

    const next = { ...question, ...patch };
    if (!hasOptions(next.type)) next.options = [];
    if (next.type !== "number") {
      next.min = null;
      next.max = null;
    }
    return next;
  });

  return { ...definition, questions: dropInvalidConditions(questions) };
}

export function addOption(definition: Definition, index: number, label: string): Definition {
  const question = definition.questions[index];
  if (!question || question.options.length >= MAX_OPTIONS) return definition;

  const options = [
    ...question.options,
    option(
      label,
      question.options.map((o) => o.key),
    ),
  ];
  return updateQuestion(definition, index, { options });
}

/**
 * Une condition ne vaut que si elle cite une question à choix PRÉCÉDENTE et des choix existants
 * (règle de l'API) : après une suppression, un déplacement ou un changement de type, on la retire
 * plutôt que de laisser l'enregistrement échouer.
 */
function dropInvalidConditions(questions: Question[]): Question[] {
  return questions.map((question, index) => {
    const condition = question.visible_if;
    if (!condition) return question;

    const source = questions.slice(0, index).find((q) => q.key === condition.question);
    const valid =
      source !== undefined &&
      hasOptions(source.type) &&
      condition.equals.length > 0 &&
      condition.equals.every((key) => source.options.some((o) => o.key === key));

    return valid ? question : { ...question, visible_if: null };
  });
}

export function unknownVariables(text: string): string[] {
  const unknown = [...text.matchAll(VARIABLE)]
    .map((match) => match[1] ?? "")
    .filter((name) => !(name in SCRIPT_VARIABLES));
  return [...new Set(unknown)];
}

export function renderScript(text: string, values: Partial<Record<string, string | null>>): string {
  return text.replace(VARIABLE, (whole, name: string) => {
    const variable = SCRIPT_VARIABLES[name];
    if (!variable) return whole;
    const value = values[name]?.trim() ?? "";
    return value !== "" ? value : variable.fallback;
  });
}

export type Answers = Record<string, string | string[] | number | null | undefined>;

/** Questions affichées compte tenu des réponses déjà données (conditions « afficher si »). */
export function visibleQuestions(definition: Definition, answers: Answers): Question[] {
  return definition.questions.filter((question) => {
    const condition = question.visible_if;
    if (!condition) return true;

    const answer = answers[condition.question];
    const given = Array.isArray(answer) ? answer : typeof answer === "string" ? [answer] : [];
    return given.some((key) => condition.equals.includes(key));
  });
}

/** Erreurs 422 de l'API (`definition.questions.N…`) regroupées par question. */
export function errorsByQuestion(errors: Record<string, string[]>): {
  general: string[];
  questions: Record<number, string[]>;
} {
  const result: { general: string[]; questions: Record<number, string[]> } = { general: [], questions: {} };

  for (const [path, messages] of Object.entries(errors)) {
    const match = /^definition\.questions\.(\d+)/.exec(path);
    if (match?.[1] !== undefined) {
      const index = Number(match[1]);
      result.questions[index] = [...(result.questions[index] ?? []), ...messages];
    } else {
      result.general.push(...messages);
    }
  }

  return result;
}

/**
 * Changer le libellé d'une question. Sa clé (future colonne d'export) suit le libellé seulement
 * si la question n'a jamais été publiée ET que la clé dérivait de l'ancien libellé ; les conditions
 * qui citaient l'ancienne clé sont mises à jour.
 */
export function relabelQuestion(
  definition: Definition,
  index: number,
  label: string,
  publishedKeys: ReadonlySet<string>,
): Definition {
  const question = definition.questions[index];
  if (!question) return definition;

  const others = definition.questions.filter((_, i) => i !== index).map((q) => q.key);
  const derived = question.key === slugKey(question.label, others);
  if (publishedKeys.has(question.key) || !derived) return updateQuestion(definition, index, { label });

  const key = slugKey(label, others);
  const questions = definition.questions.map((q, i) => {
    if (i === index) return { ...q, label, key };
    return q.visible_if?.question === question.key ? { ...q, visible_if: { ...q.visible_if, question: key } } : q;
  });

  return { ...definition, questions };
}
