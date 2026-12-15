import { z } from "zod";

import type { components } from "@/lib/api/schema";

export type SystemHealth = components["schemas"]["SystemHealthResource"];
export type HealthCheck = SystemHealth["checks"][number];
export type HealthStatus = SystemHealth["status"];
export type SeriesPoint = SystemHealth["series"]["points"][number];

/** Plage des courbes, portée par l'URL (« ?plage=7j ») : vue partageable, validée par zod. */
export const RANGES = [
  { id: "24h", param: "24h", label: "24 heures" },
  { id: "7d", param: "7j", label: "7 jours" },
] as const;

export type SystemRange = (typeof RANGES)[number]["id"];

const rangeSchema = z.enum(["24h", "7j"]).catch("24h");

export function parseRange(params: URLSearchParams): SystemRange {
  const param = rangeSchema.parse(params.get("plage") ?? "24h");

  return RANGES.find((range) => range.param === param)?.id ?? "24h";
}

export function toRangeSearchParams(range: SystemRange): URLSearchParams {
  const params = new URLSearchParams();
  if (range !== "24h") params.set("plage", RANGES.find((r) => r.id === range)?.param ?? "24h");

  return params;
}

/** Libellés d'état : la couleur n'est jamais seule porteuse de sens. */
export const STATUS_LABELS: Record<HealthStatus, string> = {
  ok: "Normal",
  warning: "Attention",
  critical: "Incident",
};

export function overallMessage(health: Pick<SystemHealth, "checks">): string {
  const critical = health.checks.filter((check) => check.status === "critical").length;
  const warnings = health.checks.filter((check) => check.status === "warning").length;

  if (critical > 0)
    return `${critical} incident${critical > 1 ? "s" : ""} en cours${warnings > 0 ? `, ${warnings} point${warnings > 1 ? "s" : ""} d'attention` : ""}.`;
  if (warnings > 0) return `${warnings} point${warnings > 1 ? "s" : ""} d'attention.`;

  return "Tous les services fonctionnent normalement.";
}

const BYTE_UNITS = ["o", "Ko", "Mo", "Go", "To"] as const;

export function formatBytes(bytes: number | null | undefined): string {
  if (bytes === null || bytes === undefined || !Number.isFinite(bytes) || bytes < 0) return "—";
  if (bytes < 1024) return `${bytes} o`;

  const power = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), BYTE_UNITS.length - 1);
  const value = bytes / 1024 ** power;

  return `${value.toLocaleString("fr-FR", { maximumFractionDigits: 1 })} ${BYTE_UNITS[power]}`;
}

/** Lecture typée d'un détail d'un contrôle (les détails sont libres côté contrat). */
export function detail<T>(
  check: HealthCheck | undefined,
  key: string,
  guard: (value: unknown) => value is T,
): T | null {
  const value = check?.details[key];

  return guard(value) ? value : null;
}

export const isNumber = (value: unknown): value is number => typeof value === "number" && Number.isFinite(value);
export const isString = (value: unknown): value is string => typeof value === "string";
export const isBoolean = (value: unknown): value is boolean => typeof value === "boolean";
export const isRecord = (value: unknown): value is Record<string, unknown> =>
  typeof value === "object" && value !== null && !Array.isArray(value);
