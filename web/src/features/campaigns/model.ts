import { z } from "zod";

import type { CallOutcome, Campaign, CreateCampaignBody, ResultFilters } from "./api";

/**
 * Formulaire de campagne (US-3.3) : mêmes bornes que l'API (qui revalide tout).
 */
const TIME = /^([01]\d|2[0-3]):[0-5]\d$/;
const DAY = /^\d{4}-\d{2}-\d{2}$/;

export const campaignFormSchema = z
  .object({
    name: z.string().trim().min(3, "3 caractères au moins.").max(150),
    sponsor: z.string().max(120),
    period_label: z.string().max(60),
    description: z.string().max(2000),
    starts_on: z.union([z.literal(""), z.string().regex(DAY)]),
    ends_on: z.union([z.literal(""), z.string().regex(DAY)]),
    questionnaire_version_id: z.string(),
    team_ids: z.array(z.string()).max(50),
    max_attempts: z.number().int().min(1, "1 tentative au moins.").max(10, "10 tentatives au plus."),
    retry_delay_minutes: z.number().int().min(5).max(10080),
    call_start: z.string().regex(TIME, "Heure invalide."),
    call_end: z.string().regex(TIME, "Heure invalide."),
  })
  .superRefine((values, context) => {
    if (values.starts_on && values.ends_on && values.ends_on < values.starts_on) {
      context.addIssue({ code: "custom", path: ["ends_on"], message: "La fin doit suivre le début." });
    }
    if (values.call_end <= values.call_start) {
      context.addIssue({ code: "custom", path: ["call_end"], message: "La fin de la plage doit suivre son début." });
    }
  });

export type CampaignFormValues = z.infer<typeof campaignFormSchema>;

export const EMPTY_CAMPAIGN: CampaignFormValues = {
  name: "",
  sponsor: "",
  period_label: "",
  description: "",
  starts_on: "",
  ends_on: "",
  questionnaire_version_id: "",
  team_ids: [],
  max_attempts: 3,
  retry_delay_minutes: 120,
  call_start: "08:00",
  call_end: "17:00",
};

const blankToNull = (value: string) => (value.trim() === "" ? null : value.trim());

export function toCampaignBody(values: CampaignFormValues): CreateCampaignBody {
  return {
    name: values.name.trim(),
    sponsor: blankToNull(values.sponsor),
    period_label: blankToNull(values.period_label),
    description: blankToNull(values.description),
    starts_on: blankToNull(values.starts_on),
    ends_on: blankToNull(values.ends_on),
    questionnaire_version_id: blankToNull(values.questionnaire_version_id),
    team_ids: values.team_ids,
    max_attempts: values.max_attempts,
    retry_delay_minutes: values.retry_delay_minutes,
    call_window: { start: values.call_start, end: values.call_end },
  };
}

export const RETRY_PRESETS = [30, 60, 120, 240, 1440] as const;

export function formatRetryDelay(minutes: number): string {
  if (minutes < 60) return `${minutes} min`;
  if (minutes % 1440 === 0) {
    const days = minutes / 1440;
    return `${days} jour${days > 1 ? "s" : ""}`;
  }
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  return rest === 0 ? `${hours} h` : `${hours} h ${String(rest).padStart(2, "0")}`;
}

// --- Filtres des résultats (URL) ---------------------------------------------------------------

const OUTCOME_VALUES = [
  "completed",
  "refused",
  "callback",
  "no_answer",
  "busy",
  "voicemail",
  "wrong_number",
  "out_of_target",
] as const satisfies readonly CallOutcome[];

const resultSchema = z.object({
  from: z.string().regex(DAY).optional().catch(undefined),
  to: z.string().regex(DAY).optional().catch(undefined),
  agent: z
    .string()
    .regex(/^[0-9a-hjkmnp-tv-z]{26}$/i)
    .transform((value) => value.toLowerCase())
    .optional()
    .catch(undefined),
  outcome: z.enum(OUTCOME_VALUES).optional().catch(undefined),
});

/** Filtres des résultats lus dans l'URL (vue partageable) ; toute valeur invalide est ignorée. */
export function parseResultFilters(params: URLSearchParams): ResultFilters {
  const parsed = resultSchema.parse({
    from: params.get("du") ?? undefined,
    to: params.get("au") ?? undefined,
    agent: params.get("agent") ?? undefined,
    outcome: params.get("issue") ?? undefined,
  });

  return Object.fromEntries(Object.entries(parsed).filter(([, value]) => value !== undefined)) as ResultFilters;
}

export function toResultSearchParams(filters: ResultFilters): URLSearchParams {
  const params = new URLSearchParams();
  if (filters.from) params.set("du", filters.from);
  if (filters.to) params.set("au", filters.to);
  if (filters.agent) params.set("agent", filters.agent);
  if (filters.outcome) params.set("issue", filters.outcome);
  return params;
}

// --- Accès au poste d'appel (piloté par le serveur) --------------------------------------------

export type CallNotice = { tone: "info" | "warning"; title: string; description: string };

const openingFormat = new Intl.DateTimeFormat("fr-FR", {
  weekday: "long",
  day: "numeric",
  month: "long",
  hour: "2-digit",
  minute: "2-digit",
});

/**
 * Message affiché sur la fiche d'une campagne active quand on ne peut pas appeler MAINTENANT :
 * fenêtre fermée (avec la prochaine ouverture) ou utilisateur sans poste d'appel. Le serveur
 * décide (`calling`) ; cette fonction ne fait que le dire clairement. null = rien à signaler.
 */
export function callNotice(
  campaign: Pick<Campaign, "status" | "calling" | "teams" | "ends_on">,
  manages: boolean,
): CallNotice | null {
  if (campaign.status.value !== "active") return null;

  const { access, window, opens_at } = campaign.calling;
  const teams = campaign.teams.map((team) => team.name).join(", ") || "aucune équipe";

  if (window === "ended") {
    return {
      tone: "warning",
      title: "Période d'appel terminée",
      description: manages
        ? "La date de fin est passée : plus aucun appel n'est proposé. Prolongez la date de fin ou terminez la campagne."
        : "La date de fin est passée : plus aucun appel n'est proposé.",
    };
  }

  const opening = opens_at ? openingFormat.format(new Date(opens_at)) : null;
  const closed =
    window === "not_started"
      ? `Les appels ouvrent le ${opening}.`
      : window === "outside_hours"
        ? `Hors plage d'appel : reprise ${opening}.`
        : null;

  if (access === "not_in_team" || access === "no_permission") {
    if (!manages) return null;
    return {
      tone: "info",
      title: "Le poste d'appel est réservé aux agents des équipes de la campagne",
      description: `Équipes : ${teams}. Vous n'en faites pas partie : utilisez « Tester le formulaire » pour essayer le questionnaire sans rien enregistrer.${closed ? ` ${closed}` : ""}`,
    };
  }

  return closed
    ? {
        tone: "info",
        title: window === "not_started" ? "Campagne pas encore ouverte" : "Hors plage d'appel",
        description: closed,
      }
    : null;
}
