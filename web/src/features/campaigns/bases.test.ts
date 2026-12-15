import { describe, expect, it } from "vitest";

import type { AgentBase } from "./api";
import {
  distributionTargets,
  EMPTY_CUSTOMER_FILTERS,
  filterAgents,
  fold,
  idleMessage,
  progressPercent,
  recipients,
  releasable,
  summarizePlan,
  toAssignment,
  toCustomerFilters,
} from "./bases";

const hour = () => "14:30";

describe("idleMessage", () => {
  it("distingue « aucune base », « base terminée » et « rien pour l'instant »", () => {
    expect(idleMessage("no_base", null, hour)).toContain("Aucun numéro ne vous est attribué");
    expect(idleMessage("base_finished", null, hour)).toContain("Votre base est terminée");
    expect(idleMessage("nothing_due", "2026-12-14T13:30:00Z", hour)).toContain("vers 14:30");
    expect(idleMessage("nothing_due", null, hour)).toBe("Rien à appeler pour l'instant dans votre base.");
  });
});

describe("avancement d'une base", () => {
  it("pourcentage entier, 0 pour une base vide", () => {
    expect(progressPercent({ total: 3, done: 1 })).toBe(33);
    expect(progressPercent({ total: 0, done: 0 })).toBe(0);
  });

  it("un retrait libère les numéros restants et les rappels", () => {
    expect(releasable({ remaining: 4, callbacks: 2 })).toBe(6);
  });
});

describe("toAssignment", () => {
  it("aucune attribution : jamais d'agent envoyé", () => {
    expect(toAssignment("none", ["a"])).toEqual({ mode: "none" });
  });

  it("« Attribuer à » exige exactement un agent", () => {
    expect(toAssignment("agent", ["a"])).toEqual({ mode: "agent", agents: ["a"] });
    expect(toAssignment("agent", [])).toEqual({ error: "Choisissez un agent." });
    expect(toAssignment("agent", ["a", "b"])).toEqual({ error: "Choisissez un agent." });
  });

  it("« Répartir » exige au moins un agent", () => {
    expect(toAssignment("distribute", ["a", "b"])).toEqual({ mode: "distribute", agents: ["a", "b"] });
    expect(toAssignment("distribute", [])).toEqual({ error: "Choisissez au moins un agent." });
  });
});

describe("toCustomerFilters", () => {
  it("omet les champs vides", () => {
    expect(toCustomerFilters(EMPTY_CUSTOMER_FILTERS)).toEqual({});
  });

  it("traduit le formulaire en filtres de l'API", () => {
    expect(
      toCustomerFilters({ ...EMPTY_CUSTOMER_FILTERS, language: "ln", ticketOpen: true, ticketFrom: "2026-12-01" }),
    ).toEqual({ language: "ln", ticket_open: true, ticket_from: "2026-12-01" });
  });
});

describe("répartition à grande échelle", () => {
  const team = (id: string) => ({ id, name: id.toUpperCase() });
  const agent = (id: string, name: string, base: Partial<AgentBase> = {}): AgentBase => ({
    id,
    name,
    username: fold(name).replace(" ", "."),
    team: team("t1"),
    eligible: true,
    total: 0,
    remaining: 0,
    callbacks: 0,
    done: 0,
    ...base,
  });
  const agents = [
    agent("a1", "Grâce Ilunga", { remaining: 5 }),
    agent("a2", "Awa Diallo", { remaining: 1, callbacks: 1 }),
    agent("a3", "Kale Mbuyi", { team: team("t2") }),
    agent("a4", "Ancien", { eligible: false }),
  ];

  it("recherche sans accents ni majuscules, sur le nom et l'identifiant", () => {
    expect(filterAgents(agents, { query: "GRACE", team: null, sort: "name" }).map((a) => a.id)).toEqual(["a1"]);
    expect(filterAgents(agents, { query: "awa.d", team: null, sort: "name" }).map((a) => a.id)).toEqual(["a2"]);
  });

  it("filtre par équipe, écarte les non-éligibles, trie par charge puis nom", () => {
    expect(filterAgents(agents, { query: "", team: "t1", sort: "load" }).map((a) => a.id)).toEqual(["a2", "a1"]);
    expect(filterAgents(agents, { query: "", team: null, sort: "load" }).map((a) => a.id)).toEqual(["a3", "a2", "a1"]);
  });

  it("destinataires : membres des équipes cochées + agents cochés, chacun une fois", () => {
    const result = recipients(agents, new Set(["t1"]), new Set(["a3", "a1"]));
    expect(result.map((a) => a.id)).toEqual(["a1", "a2", "a3"]);
  });

  it("la requête ne renvoie pas un agent déjà couvert par son équipe", () => {
    expect(distributionTargets(agents, new Set(["t1"]), new Set(["a1", "a3"]))).toEqual({
      teams: ["t1"],
      agents: ["a3"],
    });
  });

  it("résumé d'aperçu : fourchette et agents sans part", () => {
    expect(summarizePlan([{ count: 3 }, { count: 2 }, { count: 0 }])).toEqual({
      total: 5,
      receiving: 2,
      idle: 1,
      min: 2,
      max: 3,
    });
    expect(summarizePlan([])).toEqual({ total: 0, receiving: 0, idle: 0, min: 0, max: 0 });
  });
});
