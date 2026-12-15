import type { AgentBase, CustomerFilters, ImportAssignment } from "./api";

/**
 * Bases d'appel par agent (US-B1 à B4) — règles d'affichage pures, testées sans interface.
 * Le serveur décide de tout (raisons, éligibilité, compteurs) ; ici, on ne fait que les présenter.
 */

export type IdleReason = "nothing_due" | "base_finished" | "no_base";
export type BaseCounters = { total: number; to_call: number; callbacks: number; done: number };

/** Message du poste d'appel quand « Appel suivant » ne renvoie rien. */
export function idleMessage(reason: IdleReason, nextDueAt: string | null, format: (date: Date) => string): string {
  switch (reason) {
    case "no_base":
      return "Aucun numéro ne vous est attribué sur cette campagne : votre superviseur doit vous en répartir.";
    case "base_finished":
      return "Votre base est terminée : tous vos numéros ont été traités. Voyez votre superviseur pour en recevoir d'autres.";
    case "nothing_due":
      return nextDueAt
        ? `Rien à appeler pour l'instant : vos relances et rappels reprennent vers ${format(new Date(nextDueAt))}.`
        : "Rien à appeler pour l'instant dans votre base.";
  }
}

/** Avancement d'une base, en pourcentage entier (0 si vide). */
export function progressPercent(base: Pick<BaseCounters, "total" | "done">): number {
  return base.total === 0 ? 0 : Math.round((base.done / base.total) * 100);
}

/** Numéros qu'un retrait libérerait : tout ce qui n'est pas terminé. */
export function releasable(agent: Pick<AgentBase, "remaining" | "callbacks">): number {
  return agent.remaining + agent.callbacks;
}

export type AssignmentMode = ImportAssignment["mode"];

/**
 * Options d'attribution choisies à l'écran → corps de requête, ou message d'erreur.
 * « Attribuer à » : exactement un agent ; « Répartir » : au moins un.
 */
export function toAssignment(mode: AssignmentMode, agents: readonly string[]): ImportAssignment | { error: string } {
  if (mode === "none") return { mode };
  if (mode === "agent") return agents.length === 1 ? { mode, agents: [...agents] } : { error: "Choisissez un agent." };

  return agents.length > 0 ? { mode, agents: [...agents] } : { error: "Choisissez au moins un agent." };
}

export type CustomerFilterForm = {
  language: string;
  ticketCategory: string;
  ticketOpen: boolean;
  ticketFrom: string;
  ticketTo: string;
  createdFrom: string;
  createdTo: string;
};

export const EMPTY_CUSTOMER_FILTERS: CustomerFilterForm = {
  language: "",
  ticketCategory: "",
  ticketOpen: false,
  ticketFrom: "",
  ticketTo: "",
  createdFrom: "",
  createdTo: "",
};

/** Formulaire → filtres de l'API : les champs vides sont omis (le serveur n'accepte que la liste blanche). */
export function toCustomerFilters(form: CustomerFilterForm): CustomerFilters {
  const filters: CustomerFilters = {};
  if (form.language) filters.language = form.language;
  if (form.ticketCategory) filters.ticket_category = form.ticketCategory;
  if (form.ticketOpen) filters.ticket_open = true;
  if (form.ticketFrom) filters.ticket_from = form.ticketFrom;
  if (form.ticketTo) filters.ticket_to = form.ticketTo;
  if (form.createdFrom) filters.created_from = form.createdFrom;
  if (form.createdTo) filters.created_to = form.createdTo;

  return filters;
}

// --- Répartition à grande échelle (équipes + agents, jusqu'à 1000) ---------------------------

export type AgentSort = "load" | "name";
export type AgentFilter = { query: string; team: string | null; sort: AgentSort };

/** Charge en cours d'un agent : ce qui reste à traiter dans sa base. */
export const load = (agent: Pick<AgentBase, "remaining" | "callbacks">) => agent.remaining + agent.callbacks;

/** Minuscules sans accents : « Grâce » se trouve en tapant « grace ». */
export const fold = (text: string) =>
  text
    .normalize("NFD")
    .replace(/\p{Diacritic}/gu, "")
    .toLowerCase();

/** Agents éligibles visibles : recherche (nom, identifiant), équipe, tri. Fonction pure, O(n log n). */
export function filterAgents(agents: readonly AgentBase[], filter: AgentFilter): AgentBase[] {
  const needle = fold(filter.query.trim());
  const visible = agents.filter(
    (agent) =>
      agent.eligible &&
      (filter.team === null || agent.team?.id === filter.team) &&
      (needle === "" || fold(agent.name).includes(needle) || fold(agent.username).includes(needle)),
  );

  return visible.sort((a, b) =>
    filter.sort === "load"
      ? load(a) - load(b) || a.name.localeCompare(b.name, "fr")
      : a.name.localeCompare(b.name, "fr"),
  );
}

/**
 * Agents qui recevront une part : membres éligibles des équipes cochées, plus les agents cochés.
 * Ensembles (appartenance O(1)) : reste instantané avec un millier d'agents.
 */
export function recipients(agents: readonly AgentBase[], teams: ReadonlySet<string>, picked: ReadonlySet<string>) {
  return agents.filter(
    (agent) => agent.eligible && ((agent.team !== null && teams.has(agent.team.id)) || picked.has(agent.id)),
  );
}

/** Corps de la requête : les agents déjà couverts par une équipe cochée ne sont pas renvoyés. */
export function distributionTargets(
  agents: readonly AgentBase[],
  teams: ReadonlySet<string>,
  picked: ReadonlySet<string>,
) {
  const covered = new Set(
    agents.filter((agent) => agent.team !== null && teams.has(agent.team.id)).map((agent) => agent.id),
  );

  return { teams: [...teams], agents: [...picked].filter((id) => !covered.has(id)) };
}

/** Résumé d'un aperçu : combien d'agents reçoivent quelque chose, et dans quelle fourchette. */
export function summarizePlan(plan: readonly { count: number }[]) {
  const counts = plan.map((row) => row.count);
  const receiving = counts.filter((count) => count > 0);

  return {
    total: counts.reduce((sum, count) => sum + count, 0),
    receiving: receiving.length,
    idle: counts.length - receiving.length,
    min: receiving.length ? Math.min(...receiving) : 0,
    max: receiving.length ? Math.max(...receiving) : 0,
  };
}
