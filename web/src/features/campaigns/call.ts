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
