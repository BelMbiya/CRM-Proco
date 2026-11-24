import { describe, expect, it } from "vitest";

import {
  type CampaignFormValues,
  callNotice,
  campaignFormSchema,
  formatRetryDelay,
  parseResultFilters,
  toCampaignBody,
  toResultSearchParams,
} from "./model";

const valid: CampaignFormValues = {
  name: "RNPS Détracteurs — mars 2026",
  sponsor: "Vodacom Congo",
  period_label: "Mars 2026",
  description: "",
  starts_on: "2026-11-23",
  ends_on: "2026-12-15",
  questionnaire_version_id: "01jtversion000000000000000",
  team_ids: ["01jtteam00000000000000000a"],
  max_attempts: 3,
  retry_delay_minutes: 120,
  call_start: "08:00",
  call_end: "17:00",
};

describe("formulaire de campagne", () => {
  it("accepte une campagne complète", () => {
    expect(campaignFormSchema.safeParse(valid).success).toBe(true);
  });

  it("refuse une fin avant le début, une plage horaire inversée, des relances hors bornes", () => {
    const errors = (values: Partial<CampaignFormValues>) =>
      campaignFormSchema.safeParse({ ...valid, ...values }).error?.issues.map((issue) => issue.path.join("."));

    expect(errors({ ends_on: "2026-11-01" })).toContain("ends_on");
    expect(errors({ call_start: "18:00", call_end: "08:00" })).toContain("call_end");
    expect(errors({ max_attempts: 11 })).toContain("max_attempts");
    expect(errors({ name: "ab" })).toContain("name");
  });

  it("convertit vers le corps de l'API (champs vides → null, plage horaire groupée)", () => {
    expect(toCampaignBody({ ...valid, description: "  ", sponsor: "" })).toEqual({
      name: "RNPS Détracteurs — mars 2026",
      sponsor: null,
      period_label: "Mars 2026",
      description: null,
      starts_on: "2026-11-23",
      ends_on: "2026-12-15",
      questionnaire_version_id: "01jtversion000000000000000",
      team_ids: ["01jtteam00000000000000000a"],
      max_attempts: 3,
      retry_delay_minutes: 120,
      call_window: { start: "08:00", end: "17:00" },
    });
  });

  it("sans questionnaire choisi, n'en envoie aucun (brouillon à compléter)", () => {
    expect(toCampaignBody({ ...valid, questionnaire_version_id: "" }).questionnaire_version_id).toBeNull();
  });
});

describe("délai de relance lisible", () => {
  it("minutes, heures, jours", () => {
    expect(formatRetryDelay(30)).toBe("30 min");
    expect(formatRetryDelay(120)).toBe("2 h");
    expect(formatRetryDelay(90)).toBe("1 h 30");
    expect(formatRetryDelay(1440)).toBe("1 jour");
    expect(formatRetryDelay(2880)).toBe("2 jours");
  });
});

describe("filtres des résultats dans l'URL", () => {
  const AGENT = "01jtagent0000000000000000a";

  it("lit des filtres valides et ignore le reste (🛡️ valeurs inconnues, ULID mal formé, dates invalides)", () => {
    expect(
      parseResultFilters(new URLSearchParams(`du=2026-11-01&au=2026-11-23&agent=${AGENT}&issue=completed`)),
    ).toEqual({
      from: "2026-11-01",
      to: "2026-11-23",
      agent: AGENT,
      outcome: "completed",
    });
    expect(parseResultFilters(new URLSearchParams("du=hier&agent=1' OR 1=1&issue=drop"))).toEqual({});
  });

  it("aller-retour stable, sans paramètre vide", () => {
    const filters = { from: "2026-11-01", outcome: "refused" as const };
    expect(toResultSearchParams(filters).toString()).toBe("du=2026-11-01&issue=refused");
    expect(parseResultFilters(toResultSearchParams(filters))).toEqual(filters);
  });
});

describe("accès au poste d'appel expliqué", () => {
  type Input = Parameters<typeof callNotice>[0];
  const active = (calling: Partial<Input["calling"]>): Input => ({
    status: { value: "active", label: "Active" },
    teams: [{ id: "01jtteam00000000000000000a", name: "Service client" }] as Input["teams"],
    ends_on: "2027-03-29",
    calling: { access: null, window: "open", opens_at: null, ...calling },
  });

  it("rien à signaler quand l'agent peut appeler maintenant", () => {
    expect(callNotice(active({}), false)).toBeNull();
  });

  it("avant le début : la date d'ouverture est donnée", () => {
    const notice = callNotice(active({ window: "not_started", opens_at: "2026-11-29T08:00:00+01:00" }), false);
    expect(notice?.title).toBe("Campagne pas encore ouverte");
    expect(notice?.description).toMatch(/^Les appels ouvrent le dimanche 29 novembre/);
  });

  it("le gestionnaire hors équipe apprend pourquoi et comment tester le formulaire", () => {
    const notice = callNotice(
      active({ access: "not_in_team", window: "not_started", opens_at: "2026-11-29T08:00:00+01:00" }),
      true,
    );
    expect(notice?.description).toMatch(/Équipes : Service client/);
    expect(notice?.description).toMatch(/Tester le formulaire/);
    expect(notice?.description).toMatch(/ouvrent le dimanche 29 novembre/);
  });

  it("période terminée : le gestionnaire sait quoi faire", () => {
    expect(callNotice(active({ window: "ended" }), true)?.description).toMatch(/Prolongez la date de fin/);
  });

  it("campagne non active : pas de message (le statut parle de lui-même)", () => {
    const paused: Input = { ...active({ access: "not_active" }), status: { value: "paused", label: "En pause" } };
    expect(callNotice(paused, true)).toBeNull();
  });
});
