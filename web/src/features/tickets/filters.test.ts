import { describe, expect, it } from "vitest";

import {
  DEFAULT_TICKET_FILTERS,
  currentQuickView,
  hasRefinements,
  parseTicketFilters,
  toExportPayload,
  toTicketApiQuery,
  toTicketSearchParams,
} from "./filters";
import { type TimelineEvent, describeEvent } from "./model";

const ULID = "01jd4xq0b6n3v6e0m4n4y5tq2r";

describe("filtres de la file", () => {
  it("affiche la file ouverte par défaut", () => {
    expect(parseTicketFilters(new URLSearchParams())).toEqual(DEFAULT_TICKET_FILTERS);
    expect(toTicketSearchParams(DEFAULT_TICKET_FILTERS).toString()).toBe("");
  });

  it("aller-retour URL sans perte", () => {
    const filters = {
      ...DEFAULT_TICKET_FILTERS,
      status: "resolved" as const,
      assignee: "me" as const,
      priority: "critical" as const,
      team: ULID,
      search: "PRC-2026",
    };

    expect(parseTicketFilters(toTicketSearchParams(filters))).toEqual(filters);
  });

  it("🛡️ neutralise les valeurs trafiquées au lieu de planter", () => {
    const filters = parseTicketFilters(
      new URLSearchParams("status=volatilise&assignee=bob&priority=max&team=../../etc&category=1"),
    );

    expect(filters).toEqual(DEFAULT_TICKET_FILTERS);
  });

  it("normalise les ULID en minuscules (format de l'API)", () => {
    expect(parseTicketFilters(new URLSearchParams(`team=${ULID.toUpperCase()}`)).team).toBe(ULID);
  });

  it("traduit vers les paramètres de l'API", () => {
    expect(toTicketApiQuery(DEFAULT_TICKET_FILTERS)).toEqual({ "filter[status]": "open", per_page: 50 });
    expect(toTicketApiQuery({ ...DEFAULT_TICKET_FILTERS, status: "all", search: "  " })).toEqual({ per_page: 50 });
    expect(toTicketApiQuery({ ...DEFAULT_TICKET_FILTERS, assignee: "none" })).toMatchObject({
      "filter[assignee]": "none",
    });
  });

  it("reconnaît les vues rapides", () => {
    expect(currentQuickView(DEFAULT_TICKET_FILTERS)).toBe("open");
    expect(currentQuickView({ ...DEFAULT_TICKET_FILTERS, assignee: "me" })).toBe("mine");
    expect(currentQuickView({ ...DEFAULT_TICKET_FILTERS, status: "all" })).toBe("all");
    expect(currentQuickView({ ...DEFAULT_TICKET_FILTERS, status: "resolved" })).toBeNull();
  });

  it("détecte les filtres secondaires", () => {
    expect(hasRefinements(DEFAULT_TICKET_FILTERS)).toBe(false);
    expect(hasRefinements({ ...DEFAULT_TICKET_FILTERS, priority: "high" })).toBe(true);
  });
});

describe("export", () => {
  it("reprend exactement les filtres affichés, sans pagination", () => {
    expect(toExportPayload({ ...DEFAULT_TICKET_FILTERS, priority: "high", search: " PRC " })).toEqual({
      filter: { status: "open", priority: "high", search: "PRC" },
    });
    expect(toExportPayload({ ...DEFAULT_TICKET_FILTERS, status: "all" })).toEqual({ filter: {} });
  });
});

describe("chronologie", () => {
  const actor = { id: ULID, name: "Awa Diallo", username: "agent.demo" };
  const at = "2026-11-19T10:00:00+00:00";

  it("décrit chaque type d'événement", () => {
    const events: TimelineEvent[] = [
      {
        type: "status",
        at,
        actor,
        data: {
          from: null,
          to: { value: "new", label: "Nouveau" },
          transition: null,
          reason: null,
          duration_seconds: null,
        },
      },
      {
        type: "status",
        at,
        actor,
        data: {
          from: { value: "assigned", label: "Assigné" },
          to: { value: "in_progress", label: "En cours" },
          transition: { value: "start", label: "Démarrer le traitement" },
          reason: null,
          duration_seconds: 60,
        },
      },
      {
        type: "assignment",
        at,
        actor,
        data: { from_assignee: null, to_assignee: actor, from_team: null, to_team: null, reason: null },
      },
      { type: "comment", at, actor, data: { id: "c", body: "x", is_internal: true } },
    ];

    expect(events.map(describeEvent)).toEqual([
      "a créé le ticket",
      "a démarré le traitement",
      "a assigné le ticket à Awa Diallo",
      "a ajouté une note interne",
    ]);
  });
});
