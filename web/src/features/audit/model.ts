import { z } from "zod";

/**
 * Filtres du journal d'audit (source de vérité : l'URL) et lecture des modifications.
 */
export type AuditFilters = {
  /** Action exacte (« auth.login.failed ») ou domaine (« auth.* »). */
  action: string | null;
  /** Identifiant (ULID) de l'acteur. */
  actor: string | null;
  /** Dates locales AAAA-MM-JJ, bornes incluses. */
  from: string | null;
  to: string | null;
};

export const DEFAULT_AUDIT_FILTERS: AuditFilters = { action: null, actor: null, from: null, to: null };

export const AUDIT_DOMAINS = [
  { value: "auth.*", label: "Authentification" },
  { value: "user.*", label: "Utilisateurs" },
  { value: "role.*", label: "Rôles et permissions" },
  { value: "settings.*", label: "Paramètres" },
  { value: "security.*", label: "Sécurité" },
] as const;

const DATE = /^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/;

const schema = z.object({
  action: z
    .string()
    .max(100)
    .regex(/^[a-z_.*]+$/)
    .nullable()
    .catch(null),
  actor: z
    .string()
    .regex(/^[0-9a-z]{26}$/i)
    .nullable()
    .catch(null),
  from: z.string().regex(DATE).nullable().catch(null),
  to: z.string().regex(DATE).nullable().catch(null),
});

export function parseAuditFilters(params: URLSearchParams): AuditFilters {
  return schema.parse({
    action: params.get("action"),
    actor: params.get("actor"),
    from: params.get("from"),
    to: params.get("to"),
  });
}

export function toAuditSearchParams(filters: AuditFilters): URLSearchParams {
  const params = new URLSearchParams();

  for (const key of ["action", "actor", "from", "to"] as const) {
    const value = filters[key];
    if (value) params.set(key, value);
  }

  return params;
}

/** Bornes de période en heure locale de l'agent, converties en ISO 8601 (UTC) pour l'API. */
function startOfDay(date: string): string {
  const [year, month, day] = date.split("-").map(Number) as [number, number, number];

  return new Date(year, month - 1, day, 0, 0, 0, 0).toISOString();
}

function endOfDay(date: string): string {
  const [year, month, day] = date.split("-").map(Number) as [number, number, number];

  return new Date(year, month - 1, day, 23, 59, 59, 999).toISOString();
}

export function toAuditApiQuery(filters: AuditFilters) {
  return {
    ...(filters.action && { "filter[action]": filters.action }),
    ...(filters.actor && { "filter[actor]": filters.actor }),
    ...(filters.from && { "filter[from]": startOfDay(filters.from) }),
    ...(filters.to && { "filter[to]": endOfDay(filters.to) }),
    per_page: 50,
  };
}

/* --- Modifications avant / après ---------------------------------------------------------- */

const recordSchema = z.record(z.string(), z.unknown());
const changesSchema = z.object({ before: recordSchema.optional(), after: recordSchema.optional() });

export type ChangeRow = { field: string; before: unknown; after: unknown };

/**
 * Aligne les valeurs avant / après d'une entrée d'audit, champ par champ (union des clés, triée).
 * La donnée vient d'une colonne jsonb : sa forme est validée à l'exécution, jamais supposée.
 */
export function changeRows(changes: unknown): ChangeRow[] {
  const parsed = changesSchema.safeParse(changes);

  if (!parsed.success) return [];

  const before = parsed.data.before ?? {};
  const after = parsed.data.after ?? {};
  const fields = [...new Set([...Object.keys(before), ...Object.keys(after)])].sort();

  return fields.map((field) => ({ field, before: before[field], after: after[field] }));
}

export function formatValue(value: unknown): string {
  if (value === undefined || value === null || value === "") return "—";
  if (Array.isArray(value)) return value.length === 0 ? "(aucune)" : value.join(", ");
  if (typeof value === "object") return JSON.stringify(value);

  return String(value);
}
