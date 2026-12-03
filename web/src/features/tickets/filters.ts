import { z } from "zod";

import { TICKET_PRIORITIES, TICKET_STATUSES, type TicketPriority, type TicketStatus } from "./model";

/**
 * Filtres de la file de tickets, portés par l'URL : un superviseur peut envoyer le lien exact
 * d'une vue (« critiques non assignés de l'équipe Facturation ») à un agent.
 *
 * Le statut accepte deux valeurs synthétiques : `open` (défaut, la file de travail) et `all`.
 */
export type StatusFilter = TicketStatus | "open" | "all";
export type AssigneeFilter = "me" | "none" | null;

export type TicketFilters = {
  status: StatusFilter;
  assignee: AssigneeFilter;
  priority: TicketPriority | null;
  team: string | null;
  category: string | null;
  customer: string | null;
  search: string;
};

export const DEFAULT_TICKET_FILTERS: TicketFilters = {
  status: "open",
  assignee: null,
  priority: null,
  team: null,
  category: null,
  customer: null,
  search: "",
};

export const TICKETS_PER_PAGE = 50;
const MAX_SEARCH = 200;
const ULID = /^[0-9a-hjkmnp-tv-z]{26}$/i;

const ulid = z
  .string()
  .regex(ULID)
  .transform((value) => value.toLowerCase())
  .nullable()
  .catch(null);

const schema = z.object({
  status: z.enum([...TICKET_STATUSES, "open", "all"]).catch("open"),
  assignee: z.enum(["me", "none"]).nullable().catch(null),
  priority: z.enum(TICKET_PRIORITIES).nullable().catch(null),
  team: ulid,
  category: ulid,
  customer: ulid,
  search: z.string().max(MAX_SEARCH).catch(""),
});

export function parseTicketFilters(params: URLSearchParams): TicketFilters {
  return schema.parse({
    status: params.get("status") ?? "open",
    assignee: params.get("assignee"),
    priority: params.get("priority"),
    team: params.get("team"),
    category: params.get("category"),
    customer: params.get("customer"),
    search: (params.get("q") ?? "").slice(0, MAX_SEARCH),
  });
}

export function toTicketSearchParams(filters: TicketFilters): URLSearchParams {
  const params = new URLSearchParams();

  if (filters.status !== DEFAULT_TICKET_FILTERS.status) params.set("status", filters.status);
  if (filters.assignee) params.set("assignee", filters.assignee);
  if (filters.priority) params.set("priority", filters.priority);
  if (filters.team) params.set("team", filters.team);
  if (filters.category) params.set("category", filters.category);
  if (filters.customer) params.set("customer", filters.customer);
  if (filters.search !== "") params.set("q", filters.search);

  return params;
}

export function toTicketApiQuery(filters: TicketFilters) {
  const search = filters.search.trim();

  return {
    ...(filters.status !== "all" && { "filter[status]": filters.status }),
    ...(filters.assignee && { "filter[assignee]": filters.assignee }),
    ...(filters.priority && { "filter[priority]": filters.priority }),
    ...(filters.team && { "filter[team]": filters.team }),
    ...(filters.category && { "filter[category]": filters.category }),
    ...(filters.customer && { "filter[customer]": filters.customer }),
    ...(search !== "" && { "filter[search]": search }),
    per_page: TICKETS_PER_PAGE,
  };
}

/**
 * Corps d'une demande d'export : exactement les filtres de l'écran (« ce que je vois est ce que
 * j'exporte »), sans pagination.
 */
export function toExportPayload(filters: TicketFilters): { filter: Record<string, string> } {
  const filter: Record<string, string> = {};

  for (const [key, value] of Object.entries(toTicketApiQuery(filters))) {
    const match = /^filter\[(\w+)\]$/.exec(key);
    if (match?.[1] && typeof value === "string") filter[match[1]] = value;
  }

  return { filter };
}

// --- Vues rapides -------------------------------------------------------------------------

export type QuickView = "open" | "mine" | "unassigned" | "all";

export const QUICK_VIEWS: { id: QuickView; label: string; patch: Pick<TicketFilters, "status" | "assignee"> }[] = [
  { id: "open", label: "File ouverte", patch: { status: "open", assignee: null } },
  { id: "mine", label: "Mes tickets", patch: { status: "open", assignee: "me" } },
  { id: "unassigned", label: "Non assignés", patch: { status: "open", assignee: "none" } },
  { id: "all", label: "Tous", patch: { status: "all", assignee: null } },
];

/** Vue rapide correspondant exactement aux filtres, ou null si la combinaison est personnalisée. */
export function currentQuickView(filters: TicketFilters): QuickView | null {
  return (
    QUICK_VIEWS.find((view) => view.patch.status === filters.status && view.patch.assignee === filters.assignee)?.id ??
    null
  );
}

export function hasRefinements(filters: TicketFilters): boolean {
  return (
    filters.priority !== null ||
    filters.team !== null ||
    filters.category !== null ||
    filters.customer !== null ||
    filters.search !== ""
  );
}
