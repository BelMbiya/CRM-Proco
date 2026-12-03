import type { CallOutcome, CallSession, OutcomeBody } from "./api";
import { type Answers, type Definition, visibleQuestions } from "./definition";

/**
 * Déroulé d'un appel (US-3.5), fonctions pures partagées par le poste d'appel et ses tests.
 * Le serveur revalide tout (réponses contre la version figée, droit d'appeler, réservation).
 */

export const OUTCOMES: { value: CallOutcome; label: string; reached: boolean }[] = [
  { value: "completed", label: "Entretien abouti", reached: true },
  { value: "refused", label: "Refus", reached: true },
  { value: "callback", label: "Rappeler", reached: true },
  { value: "out_of_target", label: "Hors cible", reached: true },
  { value: "no_answer", label: "Pas de réponse", reached: false },
  { value: "busy", label: "Occupé", reached: false },
  { value: "voicemail", label: "Messagerie", reached: false },
  { value: "wrong_number", label: "Faux numéro", reached: false },
];

function chosen(answer: Answers[string]): string[] {
  return Array.isArray(answer) ? answer : typeof answer === "string" ? [answer] : [];
}

function isAnswered(answer: Answers[string]): boolean {
  if (answer === null || answer === undefined) return false;
  if (typeof answer === "string") return answer.trim() !== "";
  if (Array.isArray(answer)) return answer.length > 0;
  return true;
}

/** Actions des choix effectivement sélectionnés (questions visibles seulement). */
function chosenActions(definition: Definition, answers: Answers) {
  return visibleQuestions(definition, answers).flatMap((question) =>
    question.options.filter((option) => chosen(answers[question.key]).includes(option.key)).map((o) => o.action),
  );
}

export function missingRequired(definition: Definition, answers: Answers): string[] {
  return visibleQuestions(definition, answers)
    .filter((question) => question.required && !isAnswered(answers[question.key]))
    .map((question) => question.key);
}

/**
 * Issue proposée : un choix « terminer », « rappel » ou « hors cible » la dicte ; sinon « abouti »
 * dès que toutes les obligatoires visibles sont répondues. L'agent garde la main (il peut changer).
 */
export function suggestOutcome(definition: Definition, answers: Answers): CallOutcome | null {
  const actions = chosenActions(definition, answers);
  if (actions.includes("end_call")) return "refused";
  if (actions.includes("callback")) return "callback";
  if (actions.includes("out_of_target")) return "out_of_target";

  return missingRequired(definition, answers).length === 0 && Object.keys(answers).length > 0 ? "completed" : null;
}

export function ticketSuggested(definition: Definition, answers: Answers): boolean {
  return chosenActions(definition, answers).includes("create_ticket");
}

/** Réponses à envoyer : questions visibles, valeurs non vides (les autres sont ignorées par l'API). */
export function answersForSubmit(definition: Definition, answers: Answers): Answers {
  const result: Answers = {};
  for (const question of visibleQuestions(definition, answers)) {
    const value = answers[question.key];
    if (isAnswered(value)) result[question.key] = typeof value === "string" ? value.trim() : value;
  }
  return result;
}

/**
 * Le contrat décrit `answers` comme un tableau générique (valeurs hétérogènes : texte, nombre,
 * liste) : conversion en un seul endroit, la validation fait foi côté API.
 */
export function toOutcomeAnswers(answers: Answers): OutcomeBody["answers"] {
  return answers as unknown as OutcomeBody["answers"];
}

type Variables = CallSession["variables"];

export function flattenVariables(variables: Variables): Record<string, string | null> {
  return {
    "client.nom": variables.client.nom,
    "client.telephone": variables.client.telephone,
    "client.langue": variables.client.langue,
    "agent.nom": variables.agent.nom,
    "agent.prenom": variables.agent.prenom,
    "campagne.nom": variables.campagne.nom,
    "campagne.periode": variables.campagne.periode,
    commanditaire: variables.commanditaire,
  };
}

export type CallGuidance = {
  /** Issue retenue : celle choisie par l'agent, sinon celle proposée d'après les réponses. */
  outcome: CallOutcome | null;
  canFinish: boolean;
  /** Prochaine question obligatoire sans réponse (bloque « Entretien abouti »), pour y aller d'un clic. */
  missing: { key: string; position: number; label: string } | null;
  message: string;
};

const plural = (count: number, word: string) => `${count} ${word}${count > 1 ? "s" : ""}`;

/**
 * Ce que la barre de fin d'appel dit et permet. Jamais d'impasse : soit on peut terminer, soit
 * le message nomme ce qui manque (question obligatoire à atteindre d'un clic, ou issue à choisir).
 * Une issue sans entretien (refus, non joint…) n'exige aucune réponse, comme côté API.
 */
export function callGuidance(definition: Definition, answers: Answers, chosen: CallOutcome | null): CallGuidance {
  const suggested = suggestOutcome(definition, answers);
  const outcome = chosen ?? suggested;
  const missingKeys = missingRequired(definition, answers);
  const answered = Object.values(answers).some(isAnswered);
  const needsAnswers = outcome === "completed" || (outcome === null && answered);

  if (needsAnswers && missingKeys.length > 0) {
    const index = definition.questions.findIndex((q) => q.key === missingKeys[0]);
    const question = definition.questions[index];
    return {
      outcome,
      canFinish: false,
      missing: question ? { key: question.key, position: index + 1, label: question.label } : null,
      message: `Reste ${plural(missingKeys.length, "question")} ${missingKeys.length > 1 ? "obligatoires" : "obligatoire"} avant « Entretien abouti ».`,
    };
  }

  if (outcome === null) {
    return {
      outcome,
      canFinish: false,
      missing: null,
      message: "Répondez aux questions, ou choisissez l'issue si le client n'a pas été joint.",
    };
  }

  return {
    outcome,
    canFinish: true,
    missing: null,
    message:
      chosen === null
        ? "Issue proposée d'après les réponses : vous pouvez la changer."
        : "Vérifiez l'issue puis terminez l'appel.",
  };
}

/** Pause entre deux appels enchaînés : le temps de souffler ou de saisir un numéro soi-même. */
export const BETWEEN_CALLS_SECONDS = 5;

/** Secondes restantes avant l'appel suivant (jamais négatif, arrondi au-dessus pour l'affichage). */
export function secondsLeft(deadline: number, now: number): number {
  return Math.max(0, Math.ceil((deadline - now) / 1000));
}

/** Origine de l'appel ouvert : la liste (« Appel suivant ») ou un numéro saisi par l'agent. */
export type CallOrigin = "list" | "dial";

/** On n'enchaîne que si l'agent l'a choisi, et jamais après un numéro qu'il a saisi lui-même. */
export function shouldChain(enabled: boolean, origin: CallOrigin): boolean {
  return enabled && origin === "list";
}

/** Nom du client d'un appel : celui de sa fiche s'il est réel, sinon celui du contact (null : inconnu). */
export function clientName(call: {
  customer: { name: string; name_pending: boolean } | null;
  contact: { name: string | null };
}): string | null {
  return call.customer && !call.customer.name_pending ? call.customer.name : call.contact.name;
}
