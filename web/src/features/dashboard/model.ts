import { z } from "zod";

/**
 * Filtres du tableau de bord, portés par l'URL (vue partageable). Période par préréglage
 * (7, 30, 90 jours) — les dates exactes sont calculées au moment de l'appel.
 */
export const PERIODS = [
  { id: "7", label: "7 jours", days: 7 },
  { id: "30", label: "30 jours", days: 30 },
  { id: "90", label: "90 jours", days: 90 },
] as const;

export type PeriodId = (typeof PERIODS)[number]["id"];
export type DashboardFilters = { period: PeriodId; team: string | null; category: string | null };

export const DEFAULT_DASHBOARD_FILTERS: DashboardFilters = { period: "30", team: null, category: null };

const ULID = /^[0-9a-hjkmnp-tv-z]{26}$/i;
const ulid = z
  .string()
  .regex(ULID)
  .transform((v) => v.toLowerCase())
  .nullable()
  .catch(null);

const schema = z.object({ period: z.enum(["7", "30", "90"]).catch("30"), team: ulid, category: ulid });

export function parseDashboardFilters(params: URLSearchParams): DashboardFilters {
  return schema.parse({
    period: params.get("periode") ?? "30",
    team: params.get("equipe"),
    category: params.get("categorie"),
  });
}

export function toDashboardSearchParams(filters: DashboardFilters): URLSearchParams {
  const params = new URLSearchParams();
  if (filters.period !== "30") params.set("periode", filters.period);
  if (filters.team) params.set("equipe", filters.team);
  if (filters.category) params.set("categorie", filters.category);
  return params;
}

function isoDay(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

/** Paramètres de l'API : période glissante qui se termine aujourd'hui (incluse). */
export function toDashboardQuery(filters: DashboardFilters, today: Date = new Date()) {
  const days = PERIODS.find((period) => period.id === filters.period)?.days ?? 30;
  const from = new Date(today);
  from.setDate(today.getDate() - (days - 1));

  return {
    from: isoDay(from),
    to: isoDay(today),
    ...(filters.team && { team: filters.team }),
    ...(filters.category && { category: filters.category }),
  };
}

/**
 * Maximum « rond » d'un axe (1, 2, 5 × 10ⁿ) : graduations lisibles, barres jamais collées au bord.
 */
export function niceMax(value: number): number {
  if (value <= 0) return 1;

  const magnitude = 10 ** Math.floor(Math.log10(value));
  const step = [1, 2, 5, 10].find((m) => m * magnitude >= value) ?? 10;

  return step * magnitude;
}

/** Pourcentage affiché (« 87,5 % ») ; « — » sans donnée. */
export function formatRate(rate: number | null): string {
  return rate === null ? "—" : `${new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 1 }).format(rate)} %`;
}
