import { type Language, matchLanguage } from "@/features/customers/languages";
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
/** Champ de la fiche client qu'une question à choix unique peut alimenter (US-3.9). */
export type ProfileField = NonNullable<Question["profile_field"]>;

export const PROFILE_FIELD_LABELS: Record<ProfileField, string> = {
  preferred_language: "Langue préférée",
};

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
  "client.langue": { label: "Langue préférée du client", fallback: "" },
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
    if (next.type !== "single_choice" && next.profile_field) {
      next.profile_field = null;
      next.options = next.options.map((o) => ({ ...o, profile_value: null }));
    }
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

  // Choix ajouté vide (saisie au clavier) : clé stable « choix_N », le libellé suit à la frappe.
  const keys = question.options.map((o) => o.key);
  const key = slugKey(label.trim() || `choix ${question.options.length + 1}`, keys);
  // Valeur de fiche seulement pour une question liée (corps envoyé à l'API sans champ inutile).
  const added: Option = question.profile_field
    ? { key, label, action: null, profile_value: null }
    : { key, label, action: null };
  const options = [...question.options, added];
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

// --- Composition rapide ------------------------------------------------------------------------

type TemplateQuestion = Omit<Question, "key" | "options" | "visible_if"> & {
  options: { label: string; action: OptionAction | null; profile_value?: string | null }[];
  /** Condition sur la question précédente du même modèle (libellés de choix). */
  showIfPrevious?: string[];
};

function blank(partial: Partial<TemplateQuestion> & Pick<TemplateQuestion, "type" | "label">): TemplateQuestion {
  return { help: null, required: true, options: [], min: null, max: null, ...partial };
}

const choice = (label: string, action: OptionAction | null = null) => ({ label, action });

/**
 * Modèles en un clic, tirés des campagnes réelles (RNPS Détracteurs) : questions complètes,
 * choix et effets déjà réglés. Le concepteur n'a plus qu'à ajuster.
 */
export const QUESTION_TEMPLATES: { id: string; label: string; hint: string; questions: TemplateQuestion[] }[] = [
  {
    id: "consent",
    label: "Consentement",
    hint: "Oui · Non (fin) · Me rappeler (rappel)",
    questions: [
      blank({
        type: "single_choice",
        label: "Pouvez-vous nous accorder quelques minutes d'entretien ?",
        options: [choice("Oui"), choice("Non", "end_call"), choice("Me rappeler", "callback")],
      }),
    ],
  },
  {
    id: "language",
    label: "Langue",
    hint: "Français · Lingala · Swahili",
    questions: [
      blank({
        type: "single_choice",
        label: "Nous pouvons parler en quelle langue ?",
        // Liée à la fiche : la réponse devient la langue préférée du client (US-3.9).
        profile_field: "preferred_language",
        options: [
          { ...choice("Français"), profile_value: "fr" },
          { ...choice("Lingala"), profile_value: "ln" },
          { ...choice("Swahili"), profile_value: "sw" },
        ],
      }),
    ],
  },
  {
    id: "name",
    label: "Nom du client",
    hint: "Texte court",
    questions: [blank({ type: "short_text", label: "Puis-je connaître votre nom ?" })],
  },
  {
    id: "survey_reason",
    label: "Raison de non-participation",
    hint: "9 choix · « J'ai participé » = hors cible",
    questions: [
      blank({
        type: "single_choice",
        label:
          "Nous avons constaté que vous n'avez pas participé à notre sondage ({campagne.periode}). Votre avis est très important : pouvez-vous nous dire pourquoi ?",
        options: [
          choice("Je n'avais pas le temps"),
          choice("Le sondage était trop long"),
          choice("Je n'étais pas intéressé(e)"),
          choice("Je n'ai pas compris le message"),
          choice("Je préfère un autre canal (appel, e-mail…)"),
          choice("Je n'avais pas reçu / vu le message"),
          choice("Je ne savais pas que le sondage était gratuit"),
          choice("Problème de connexion / réseau"),
          choice("J'ai participé au sondage", "out_of_target"),
        ],
      }),
    ],
  },
  {
    id: "other_concern",
    label: "Autre préoccupation",
    hint: "Oui → ticket · précision conditionnelle",
    questions: [
      blank({
        type: "single_choice",
        label: "Avez-vous une autre préoccupation qui nécessiterait notre assistance ?",
        options: [choice("Oui", "create_ticket"), choice("Non")],
      }),
      blank({ type: "long_text", label: "Précisez la préoccupation", required: false, showIfPrevious: ["Oui"] }),
    ],
  },
  {
    id: "nps",
    label: "Note de recommandation",
    hint: "0 à 10",
    questions: [
      blank({ type: "nps", label: "Sur une échelle de 0 à 10, recommanderiez-vous {commanditaire} à un proche ?" }),
    ],
  },
  {
    id: "comment",
    label: "Commentaire libre",
    hint: "Texte long facultatif",
    questions: [blank({ type: "long_text", label: "Avez-vous un commentaire à ajouter ?", required: false })],
  },
];

export function addTemplate(definition: Definition, templateId: string): Definition {
  const template = QUESTION_TEMPLATES.find((t) => t.id === templateId);
  if (!template) return definition;

  const keys = definition.questions.map((q) => q.key);
  const added: Question[] = [];

  for (const { showIfPrevious, options, ...rest } of template.questions) {
    const key = slugKey(rest.label.replace(/\{[^}]*\}/g, ""), keys);
    keys.push(key);

    const optionKeys: string[] = [];
    // Champ de la fiche déjà alimenté par une autre question : le modèle est ajouté sans liaison.
    const linked = rest.profile_field ? !isProfileFieldFree(definition, rest.profile_field) : false;
    const built: Option[] = options.map(({ label, action, profile_value }) => {
      const optionKey = slugKey(label, optionKeys);
      optionKeys.push(optionKey);
      return { key: optionKey, label, action, profile_value: linked ? null : (profile_value ?? null) };
    });

    const previous = added.at(-1);
    const equals = showIfPrevious
      ?.map((label) => previous?.options.find((o) => o.label === label)?.key)
      .filter((k): k is string => k !== undefined);

    added.push({
      ...rest,
      profile_field: linked ? null : (rest.profile_field ?? null),
      key,
      options: built,
      visible_if: previous && equals && equals.length > 0 ? { question: previous.key, equals } : null,
    });
  }

  return { ...definition, questions: [...definition.questions, ...added].slice(0, MAX_QUESTIONS) };
}

/** Ajout express : la question tapée, du type choisi (« Oui / Non » pré-rempli). */
export function quickAdd(definition: Definition, label: string, kind: NewQuestionKind): Definition {
  const text = label.trim();
  if (text === "" || definition.questions.length >= MAX_QUESTIONS) return definition;

  const added = addQuestion(definition, kind);
  return relabelQuestion(added, added.questions.length - 1, text.slice(0, 500), new Set());
}

const BULLET = /^\s*(?:[○●•◦▪▫■□*–—-]|\d{1,2}[.)]|[a-zA-Z][.)])\s+/;

/** Une liste collée (Forms, Excel, Word) → libellés de choix propres, sans doublon, 20 au plus. */
export function parseOptionLines(text: string): string[] {
  const seen = new Set<string>();
  const labels: string[] = [];

  for (const raw of text.split(/\r?\n/)) {
    let line = raw;
    while (BULLET.test(line)) line = line.replace(BULLET, "");
    line = line.trim().slice(0, 200);

    const id = line.toLocaleLowerCase("fr");
    if (line === "" || seen.has(id)) continue;
    seen.add(id);
    labels.push(line);
  }

  return labels.slice(0, MAX_OPTIONS);
}

/** Remplace les choix ; un choix au même libellé garde sa clé et son effet (exports stables). */
export function setOptionsFromLines(definition: Definition, index: number, labels: string[]): Definition {
  const question = definition.questions[index];
  if (!question || labels.length === 0) return definition;

  const keys: string[] = [];
  const options = labels.map((label) => {
    const kept = question.options.find((o) => o.label.toLocaleLowerCase("fr") === label.toLocaleLowerCase("fr"));
    const key =
      kept && !keys.includes(kept.key) ? kept.key : slugKey(label, [...keys, ...question.options.map((o) => o.key)]);
    keys.push(key);
    const built: Option = { key, label, action: kept?.action ?? null };
    return question.profile_field ? { ...built, profile_value: kept?.profile_value ?? null } : built;
  });

  return updateQuestion(definition, index, { options });
}

export function duplicateQuestion(definition: Definition, index: number): Definition {
  const question = definition.questions[index];
  if (!question || definition.questions.length >= MAX_QUESTIONS) return definition;

  const copy: Question = {
    ...question,
    key: slugKey(
      question.label,
      definition.questions.map((q) => q.key),
    ),
    // Un champ de la fiche n'est alimenté que par une question : la copie n'est pas liée.
    profile_field: null,
    options: question.options.map((o) => ({ ...o, profile_value: null })),
  };
  const questions = [...definition.questions];
  questions.splice(index + 1, 0, copy);

  return { ...definition, questions: dropInvalidConditions(questions) };
}

/** Résumé d'une question repliée : « Choix unique · 3 choix · 1 effet · obligatoire ». */
export function summarize(question: Question): string {
  const effects = question.options.filter((o) => o.action !== null).length;
  const field = question.profile_field
    ? `→ fiche : ${PROFILE_FIELD_LABELS[question.profile_field].toLocaleLowerCase("fr")}`
    : null;

  return [
    TYPE_LABELS[question.type],
    question.options.length > 0 ? `${question.options.length} choix` : null,
    effects > 0 ? `${effects} effet${effects > 1 ? "s" : ""}` : null,
    question.visible_if ? "conditionnelle" : null,
    field,
    question.required ? "obligatoire" : null,
  ]
    .filter(Boolean)
    .join(" · ");
}

// --- Liaison à la fiche client (US-3.9) --------------------------------------------------------

/** Un champ de la fiche n'est alimenté que par une seule question (règle de l'API). */
export function isProfileFieldFree(definition: Definition, field: ProfileField, exceptIndex = -1): boolean {
  return !definition.questions.some((q, i) => i !== exceptIndex && q.profile_field === field);
}

/**
 * Lie (ou délie) une question à choix unique à un champ de la fiche. À la liaison, chaque choix
 * dont le libellé désigne une langue connue reçoit sa valeur (« Français » → fr) : rien à ressaisir.
 * Délier efface toutes les valeurs.
 */
export function linkToProfile(
  definition: Definition,
  index: number,
  field: ProfileField | null,
  languages: readonly Language[],
): Definition {
  const question = definition.questions[index];
  if (!question) return definition;
  if (field !== null && (question.type !== "single_choice" || !isProfileFieldFree(definition, field, index))) {
    return definition;
  }

  const options = question.options.map((o) => ({
    ...o,
    profile_value: field === null ? null : (o.profile_value ?? matchLanguage(languages, o.label)),
  }));

  return updateQuestion(definition, index, { profile_field: field, options });
}

export function setOptionProfileValue(
  definition: Definition,
  index: number,
  optionIndex: number,
  value: string | null,
): Definition {
  const question = definition.questions[index];
  if (!question?.profile_field || !question.options[optionIndex]) return definition;

  const options = question.options.map((o, i) => (i === optionIndex ? { ...o, profile_value: value } : o));
  return updateQuestion(definition, index, { options });
}

/** Avertissement du concepteur : une question liée dont aucun choix n'enregistre de valeur. */
export function profileLinkIncomplete(question: Question): boolean {
  return Boolean(question.profile_field) && !question.options.some((o) => o.profile_value);
}
