import { describe, expect, it } from "vitest";

import { formatDuration, formatRelative } from "./date";

describe("formatDuration", () => {
  it.each([
    [0, "0 s"],
    [59, "59 s"],
    [60, "1 min"],
    [3_599, "59 min"],
    [3_600, "1 h 00"],
    [3_900, "1 h 05"],
    [86_400, "1 j"],
    [90_000, "1 j 1 h"],
    [-5, "0 s"],
  ])("%i s → %s", (seconds, expected) => {
    expect(formatDuration(seconds)).toBe(expected);
  });
});

describe("formatRelative", () => {
  const now = new Date("2026-11-19T12:00:00Z");

  it("dit « à l'instant » sous 45 secondes", () => {
    expect(formatRelative("2026-11-19T11:59:30Z", now)).toBe("à l'instant");
  });

  it("exprime les minutes et les heures passées", () => {
    // Intl insère une espace fine insécable (U+202F) : \s la reconnaît.
    expect(formatRelative("2026-11-19T11:55:00Z", now)).toMatch(/5\smin/);
    expect(formatRelative("2026-11-19T09:00:00Z", now)).toMatch(/3\sh/);
  });

  it("utilise les jours au-delà de 24 h", () => {
    expect(formatRelative("2026-11-17T12:00:00Z", now)).toMatch(/2\sj|avant-hier/);
  });
});
