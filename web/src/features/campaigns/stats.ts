import { z } from "zod";

import {
  type ActivityFilters,
  parseActivityFilters,
  toActivityQuery,
  toActivitySearchParams,
} from "@/features/activity/model";
import type { operations } from "@/lib/api/schema";

/**
 * Statistiques des campagnes d'appels (US-3.10) : filtres portés par l'URL et fonctions pures de
 * tri et de taux. Mêmes périodes que l'activité des agents, mais 7 jours par défaut.
 */

export type CampaignStats = operations["campaigns.statistics"]["responses"][200]["content"]["application/json"]["data"];
export type CampaignStatsRow = CampaignStats["campaigns"][number];
export type AgentStatsRow = CampaignStats["agents"][number];

export type StatsFilters = ActivityFilters & { campaign: string | null };

const DEFAULT_PERIOD = "7j";

const campaignParam = z
  .string()
  .regex(/^[0-9a-hjkmnp-tv-z]{26}$/i)
  .transform((value) => value.toLowerCase())
  .nullable()
  .catch(null);

/** Filtres lus dans l'URL (vue partageable) ; toute valeur invalide est ignorée. */
export function parseStatsFilters(params: URLSearchParams): StatsFilters {
  const withDefault = new URLSearchParams(params);
  if (!withDefault.has("periode")) withDefault.set("periode", DEFAULT_PERIOD);

  return { ...parseActivityFilters(withDefault), campaign: campaignParam.parse(params.get("campagne")) };
}

export function toStatsSearchParams(filters: StatsFilters): URLSearchParams {
  const params = toActivitySearchParams(filters);
  params.set("periode", filters.period);
  if (filters.period === DEFAULT_PERIOD) params.delete("periode");
  if (filters.campaign) params.set("campagne", filters.campaign);
  return params;
}

/** Paramètres de l'API. */
export function toStatsQuery(filters: StatsFilters, today: Date = new Date()) {
  return {
    ...toActivityQuery(filters, today),
    ...(filters.campaign && { campaign: filters.campaign }),
    ...(filters.team && { team: filters.team }),
  };
}

/** Part entière en pourcentage ; null quand le total est nul (on affiche « — », jamais 0 %). */
export function rate(part: number, total: number): number | null {
  return total === 0 ? null : Math.round((part / total) * 100);
}

export function formatRate(part: number, total: number): string {
  const value = rate(part, total);
  return value === null ? "—" : `${value} %`;
}

const collator = new Intl.Collator("fr", { sensitivity: "base" });

/** Tri d'un tableau de statistiques ; sans valeur en dernier, égalité départagée par le nom. */
export function sortStats<Row extends { name: string }>(
  rows: readonly Row[],
  value: ((row: Row) => number | null) | null,
  direction: "asc" | "desc",
): Row[] {
  const sign = direction === "asc" ? 1 : -1;

  return [...rows].sort((a, b) => {
    if (value === null) return sign * collator.compare(a.name, b.name);
    const left = value(a);
    const right = value(b);
    if (left === right) return collator.compare(a.name, b.name);
    if (left === null) return 1;
    if (right === null) return -1;
    return sign * (left - right);
  });
}

const fold = (value: string) =>
  value
    .normalize("NFD")
    .replace(/\p{Diacritic}/gu, "")
    .toLowerCase();

/** Chaque mot cherché figure dans le texte, sans tenir compte des accents ni de la casse. */
export function matchesSearch(text: string, search: string): boolean {
  const target = fold(text);
  return fold(search)
    .split(/\s+/)
    .every((word) => target.includes(word));
}
