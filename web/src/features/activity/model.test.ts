import { describe, expect, it } from "vitest";

import {
  DEFAULT_ACTIVITY_FILTERS,
  canViewTeamActivity,
  hasOwnActivity,
  type AgentActivityRow,
  parseActivityFilters,
  sortAgents,
  toActivityQuery,
  toActivitySearchParams,
} from "./model";

const AGENT = "01jtagent0000000000000000a";
// Vendredi 20 novembre 2026, 15 h (heure locale).
const TODAY = new Date(2026, 10, 20, 15, 0);

const params = (query: string) => new URLSearchParams(query);

describe("filtres d'activité dans l'URL", () => {
  it("par défaut : aujourd'hui, moi-même", () => {
    expect(parseActivityFilters(params(""))).toEqual(DEFAULT_ACTIVITY_FILTERS);
    expect(DEFAULT_ACTIVITY_FILTERS).toEqual({ period: "jour", from: null, to: null, agent: null, team: null });
  });

  it("lit une période, un agent et une plage personnalisée valides", () => {
    expect(parseActivityFilters(params(`periode=7j&agent=${AGENT.toUpperCase()}`))).toEqual({
      period: "7j",
      from: null,
      to: null,
      agent: AGENT,
      team: null,
    });
    expect(parseActivityFilters(params("periode=perso&du=2026-11-02&au=2026-11-06"))).toMatchObject({
      period: "perso",
      from: "2026-11-02",
      to: "2026-11-06",
    });
  });

  it("🛡️ ignore une valeur inconnue, un identifiant mal formé ou une plage incohérente", () => {
    expect(parseActivityFilters(params("periode=1an&agent=1' OR '1'='1"))).toEqual(DEFAULT_ACTIVITY_FILTERS);
    expect(parseActivityFilters(params("periode=perso&du=2026-11-06&au=2026-11-02")).period).toBe("jour");
    expect(parseActivityFilters(params("periode=perso&du=2026-13-40&au=2026-11-02")).period).toBe("jour");
    expect(parseActivityFilters(params("periode=perso&du=2024-01-01&au=2026-11-02")).period).toBe("jour");
  });

  it("n'écrit dans l'URL que ce qui diffère du défaut (aller-retour stable)", () => {
    expect(toActivitySearchParams(DEFAULT_ACTIVITY_FILTERS).toString()).toBe("");

    const filters = { period: "perso" as const, from: "2026-11-02", to: "2026-11-06", agent: AGENT, team: AGENT };
    expect(parseActivityFilters(toActivitySearchParams(filters))).toEqual(filters);
  });
});

describe("paramètres de l'API", () => {
  it("aujourd'hui : laisse le serveur décider (fuseau de l'entreprise)", () => {
    expect(toActivityQuery(DEFAULT_ACTIVITY_FILTERS, TODAY)).toEqual({});
  });

  it("calcule hier, 7 jours, ce mois et le mois dernier", () => {
    const query = (period: "hier" | "7j" | "mois" | "mois-dernier") =>
      toActivityQuery({ ...DEFAULT_ACTIVITY_FILTERS, period }, TODAY);

    expect(query("hier")).toEqual({ from: "2026-11-19", to: "2026-11-19" });
    expect(query("7j")).toEqual({ from: "2026-11-14", to: "2026-11-20" });
    expect(query("mois")).toEqual({ from: "2026-11-01", to: "2026-11-20" });
    expect(query("mois-dernier")).toEqual({ from: "2026-10-01", to: "2026-10-31" });
  });

  it("gère le passage d'année pour le mois dernier", () => {
    expect(toActivityQuery({ ...DEFAULT_ACTIVITY_FILTERS, period: "mois-dernier" }, new Date(2027, 0, 5))).toEqual({
      from: "2026-12-01",
      to: "2026-12-31",
    });
  });

  it("transmet la plage personnalisée et l'agent", () => {
    expect(
      toActivityQuery({ period: "perso", from: "2026-11-02", to: "2026-11-06", agent: AGENT, team: null }, TODAY),
    ).toEqual({
      from: "2026-11-02",
      to: "2026-11-06",
      agent: AGENT,
    });
  });
});

describe("tri du tableau par agent", () => {
  const row = (name: string, resolved: number, closed = 0): AgentActivityRow => ({
    id: name,
    name,
    team: null,
    resolved,
    closed,
    created: 0,
    replies: 0,
    open_now: 0,
  });
  const rows = [row("Bea", 2), row("Ali", 5), row("Céline", 2, 3)];

  it("trie par indicateur décroissant, puis par nom", () => {
    expect(sortAgents(rows, "resolved", "desc").map((r) => r.name)).toEqual(["Ali", "Bea", "Céline"]);
    expect(sortAgents(rows, "closed", "desc").map((r) => r.name)).toEqual(["Céline", "Ali", "Bea"]);
  });

  it("trie par nom (ordre alphabétique français) et dans les deux sens", () => {
    expect(sortAgents(rows, "name", "asc").map((r) => r.name)).toEqual(["Ali", "Bea", "Céline"]);
    expect(sortAgents(rows, "resolved", "asc").map((r) => r.name)).toEqual(["Bea", "Céline", "Ali"]);
  });

  it("ne modifie pas le tableau reçu (cache de requête intact)", () => {
    const copy = [...rows];
    sortAgents(rows, "name", "desc");
    expect(rows).toEqual(copy);
  });
});

describe("accès à l'activité par agent", () => {
  const user = (...permissions: string[]) => ({ permissions }) as Parameters<typeof canViewTeamActivity>[0];

  it("superviseur (assigner), qualité et administrateurs (tout voir) : oui ; agent : non", () => {
    expect(canViewTeamActivity(user("tickets.view", "tickets.assign"))).toBe(true);
    expect(canViewTeamActivity(user("tickets.view", "tickets.view-all"))).toBe(true);
    expect(canViewTeamActivity(user("tickets.view", "tickets.transition"))).toBe(false);
    expect(canViewTeamActivity(null)).toBe(false);
  });

  it("seuls ceux qui traitent des tickets ont une activité propre", () => {
    expect(hasOwnActivity(user("tickets.transition"))).toBe(true);
    expect(hasOwnActivity(user("tickets.view", "tickets.view-all", "tickets.export"))).toBe(false);
  });
});
