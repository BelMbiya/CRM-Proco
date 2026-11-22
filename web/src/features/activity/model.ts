import { z } from "zod";

import type { operations } from "@/lib/api/schema";
import { type CurrentUser, can } from "@/lib/auth/permissions";

/**
 * Activité des agents (US-2.8) : filtres portés par l'URL (vue partageable, validée par zod) et
 * fonctions pures de calcul de période et de tri.
 */

export const ACTIVITY_PERIODS = [
  { id: "jour", label: "Aujourd'hui" },
  { id: "hier", label: "Hier" },
  { id: "7j", label: "7 jours" },
  { id: "mois", label: "Ce mois" },
  { id: "mois-dernier", label: "Mois dernier" },
  { id: "perso", label: "Période…" },
] as const;

export type ActivityPeriod = (typeof ACTIVITY_PERIODS)[number]["id"];

export type ActivityFilters = {
  period: ActivityPeriod;
  /** Plage personnalisée (AAAA-MM-JJ), seulement pour `perso`. */
  from: string | null;
  to: string | null;
  /** Agent consulté (ULID) ; `null` = moi. */
  agent: string | null;
  /** Équipe (ULID) pour la vue « par agent ». */
  team: string | null;
};

/** Ligne « par agent » : type issu du contrat OpenAPI (un champ renommé côté API casse la compilation). */
export type AgentActivityRow =
  operations["activity.agents"]["responses"][200]["content"]["application/json"]["data"][number];

export type AgentActivity = operations["activity.show"]["responses"][200]["content"]["application/json"]["data"];

export const DEFAULT_ACTIVITY_FILTERS: ActivityFilters = {
  period: "jour",
  from: null,
  to: null,
  agent: null,
  team: null,
};

/** Même borne que l'API : une période d'un an au plus. */
const MAX_DAYS = 366;
const DAY_MS = 86_400_000;

const ULID = /^[0-9a-hjkmnp-tv-z]{26}$/i;
const ISO_DAY = /^\d{4}-\d{2}-\d{2}$/;
const ulid = z
  .string()
  .regex(ULID)
  .transform((value) => value.toLowerCase())
  .nullable()
  .catch(null);

function isValidDay(value: string): boolean {
  if (!ISO_DAY.test(value)) return false;
  const [year, month, day] = value.split("-").map(Number) as [number, number, number];
  const date = new Date(Date.UTC(year, month - 1, day));

  return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
}

function daysBetween(from: string, to: string): number {
  return (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / DAY_MS;
}

const schema = z
  .object({
    period: z.enum(ACTIVITY_PERIODS.map((period) => period.id) as [ActivityPeriod, ...ActivityPeriod[]]).catch("jour"),
    from: z.string().refine(isValidDay).nullable().catch(null),
    to: z.string().refine(isValidDay).nullable().catch(null),
    agent: ulid,
    team: ulid,
  })
  .transform((filters): ActivityFilters => {
    if (filters.period !== "perso") return { ...filters, from: null, to: null };

    const coherent =
      filters.from !== null &&
      filters.to !== null &&
      daysBetween(filters.from, filters.to) >= 0 &&
      daysBetween(filters.from, filters.to) <= MAX_DAYS;

    // Plage incohérente : retour au défaut plutôt qu'une erreur de l'API.
    return coherent ? filters : { ...filters, period: "jour", from: null, to: null };
  });

export function parseActivityFilters(params: URLSearchParams): ActivityFilters {
  return schema.parse({
    period: params.get("periode") ?? "jour",
    from: params.get("du"),
    to: params.get("au"),
    agent: params.get("agent"),
    team: params.get("equipe"),
  });
}

export function toActivitySearchParams(filters: ActivityFilters): URLSearchParams {
  const params = new URLSearchParams();
  if (filters.period !== "jour") params.set("periode", filters.period);
  if (filters.period === "perso" && filters.from && filters.to) {
    params.set("du", filters.from);
    params.set("au", filters.to);
  }
  if (filters.agent) params.set("agent", filters.agent);
  if (filters.team) params.set("equipe", filters.team);
  return params;
}

function isoDay(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

function shift(date: Date, days: number): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
}

/**
 * Paramètres de l'API. « Aujourd'hui » n'envoie aucune date : le serveur l'évalue dans le fuseau
 * de l'entreprise. Les autres périodes partent de la date locale du poste.
 */
export function toActivityQuery(
  filters: ActivityFilters,
  today: Date = new Date(),
): { from?: string; to?: string; agent?: string } {
  const agent = filters.agent ? { agent: filters.agent } : {};
  const range = (from: Date, to: Date) => ({ from: isoDay(from), to: isoDay(to), ...agent });

  switch (filters.period) {
    case "jour":
      return agent;
    case "hier":
      return range(shift(today, -1), shift(today, -1));
    case "7j":
      return range(shift(today, -6), today);
    case "mois":
      return range(new Date(today.getFullYear(), today.getMonth(), 1), today);
    case "mois-dernier":
      return range(
        new Date(today.getFullYear(), today.getMonth() - 1, 1),
        new Date(today.getFullYear(), today.getMonth(), 0),
      );
    case "perso":
      return filters.from && filters.to ? { from: filters.from, to: filters.to, ...agent } : agent;
  }
}

export type AgentSortKey = "name" | "resolved" | "closed" | "created" | "replies" | "open_now";

const collator = new Intl.Collator("fr", { sensitivity: "base" });

/** Tri du tableau par agent ; égalité départagée par le nom. Ne modifie pas l'entrée. */
export function sortAgents(rows: readonly AgentActivityRow[], key: AgentSortKey, direction: "asc" | "desc") {
  const sign = direction === "asc" ? 1 : -1;

  return [...rows].sort((a, b) => {
    const primary = key === "name" ? collator.compare(a.name, b.name) : a[key] - b[key];
    return primary !== 0 ? sign * primary : collator.compare(a.name, b.name);
  });
}

/**
 * Même règle que l'API (AgentScope) : « voir tous les tickets » ou « assigner » donne accès à
 * l'activité par agent. L'API reste juge (403/404) ; l'interface se contente de ne pas proposer.
 */
export function canViewTeamActivity(user: Pick<CurrentUser, "permissions"> | null | undefined): boolean {
  return can(user, "tickets.view-all") || can(user, "tickets.assign");
}

/** Un compte qui ne traite pas de tickets (qualité) n'a pas d'activité propre à consulter. */
export function hasOwnActivity(user: Pick<CurrentUser, "permissions"> | null | undefined): boolean {
  return can(user, "tickets.transition");
}
