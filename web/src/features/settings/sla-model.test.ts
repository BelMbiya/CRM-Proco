import { describe, expect, it } from "vitest";

import { dayProblem, formatHoliday, hoursProblem, hoursToMinutes, minutesToHours, parseHoliday } from "./sla-model";

describe("paramètres SLA", () => {
  it("contrôle les plages d'une journée", () => {
    expect(
      dayProblem([
        ["08:00", "12:00"],
        ["13:00", "17:00"],
      ]),
    ).toBeNull();
    expect(dayProblem([["17:00", "08:00"]])).toMatch(/fin/);
    expect(
      dayProblem([
        ["08:00", "13:00"],
        ["12:00", "17:00"],
      ]),
    ).toMatch(/chevauchent/);
    expect(dayProblem([["8h", "17h"]])).toMatch(/HH:MM/);
    expect(dayProblem([])).toBeNull();
  });

  it("exige au moins un jour ouvert", () => {
    expect(hoursProblem({ "1": [] })).not.toBeNull();
    expect(hoursProblem({ "1": [["08:00", "17:00"]] })).toBeNull();
  });

  it("convertit les jours fériés saisis en français", () => {
    expect(parseHoliday("30/6")).toBe("06-30");
    expect(parseHoliday("24/12/2026")).toBe("2026-12-24");
    expect(parseHoliday("31/02")).toBeNull();
    expect(parseHoliday("demain")).toBeNull();
    expect(formatHoliday("06-30")).toBe("30/06 (chaque année)");
    expect(formatHoliday("2026-12-24")).toBe("24/12/2026");
  });

  it("convertit heures et minutes ouvrées", () => {
    expect(minutesToHours(90)).toBe("1,5");
    expect(hoursToMinutes("1,5")).toBe(90);
    expect(hoursToMinutes("0")).toBeNull();
    expect(hoursToMinutes("abc")).toBeNull();
  });
});
