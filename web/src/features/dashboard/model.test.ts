import { describe, expect, it } from "vitest";

import {
  DEFAULT_DASHBOARD_FILTERS,
  formatRate,
  niceMax,
  parseDashboardFilters,
  toDashboardQuery,
  toDashboardSearchParams,
} from "./model";

describe("tableau de bord", () => {
  it("lit et écrit les filtres dans l'URL, en neutralisant les valeurs trafiquées", () => {
    expect(parseDashboardFilters(new URLSearchParams("periode=7"))).toEqual({
      ...DEFAULT_DASHBOARD_FILTERS,
      period: "7",
    });
    expect(parseDashboardFilters(new URLSearchParams("periode=999&equipe=../x"))).toEqual(DEFAULT_DASHBOARD_FILTERS);
    expect(toDashboardSearchParams(DEFAULT_DASHBOARD_FILTERS).toString()).toBe("");
  });

  it("calcule une période glissante qui inclut aujourd'hui", () => {
    expect(toDashboardQuery({ ...DEFAULT_DASHBOARD_FILTERS, period: "7" }, new Date(2026, 10, 20))).toEqual({
      from: "2026-11-14",
      to: "2026-11-20",
    });
  });

  it("arrondit les axes à des valeurs lisibles", () => {
    expect([0, 1, 3, 7, 12, 48, 230].map(niceMax)).toEqual([1, 1, 5, 10, 20, 50, 500]);
  });

  it("formate les taux", () => {
    expect(formatRate(87.5)).toBe("87,5 %");
    expect(formatRate(null)).toBe("—");
  });
});
