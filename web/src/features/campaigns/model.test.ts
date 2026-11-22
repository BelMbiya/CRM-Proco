import { describe, expect, it } from "vitest";

import { type CampaignFormValues, campaignFormSchema, formatRetryDelay, toCampaignBody } from "./model";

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
