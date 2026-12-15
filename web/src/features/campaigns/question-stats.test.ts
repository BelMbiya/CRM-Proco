import { describe, expect, it } from "vitest";

import { headline, leaders, median, npsBreakdown, optionRows, type ReportQuestion, share } from "./question-stats";

const question = (patch: Partial<ReportQuestion>): ReportQuestion => ({
  key: "q",
  label: "Question",
  type: "single_choice",
  answered: 0,
  options: [],
  average: null,
  distribution: [],
  ...patch,
});
const nps = (counts: number[]) => counts.map((count, value) => ({ value, count }));

describe("optionRows", () => {
  it("trie par nombre, parts des répondants, rangs ex æquo partagés", () => {
    const rows = optionRows({
      answered: 11,
      options: [
        { key: "yes", label: "Oui", count: 4 },
        { key: "no", label: "Non", count: 6 },
        { key: "later", label: "Me rappeler", count: 1 },
        { key: "maybe", label: "Peut-être", count: 4 },
      ],
    });
    expect(rows.map((row) => [row.key, row.percent, row.rank])).toEqual([
      ["no", 55, 1],
      ["yes", 36, 2],
      ["maybe", 36, 2],
      ["later", 9, 4],
    ]);
  });

  it("aucune réponse : 0 %, jamais de division par zéro", () => {
    expect(optionRows({ answered: 0, options: [{ key: "a", label: "A", count: 0 }] })[0]?.percent).toBe(0);
    expect(share(1, 0)).toBe(0);
  });
});

describe("npsBreakdown", () => {
  it("promoteurs moins détracteurs, en points", () => {
    // 2 détracteurs (3, 6), 1 passif (7), 1 promoteur (9) → (1 - 2) / 4 = -25
    const result = npsBreakdown(nps([0, 0, 0, 1, 0, 0, 1, 1, 0, 1, 0]));
    expect(result.score).toBe(-25);
    expect(result.groups.map((group) => [group.key, group.count, group.percent])).toEqual([
      ["detractors", 2, 50],
      ["passives", 1, 25],
      ["promoters", 1, 25],
    ]);
  });

  it("sans réponse : pas de score", () => {
    expect(npsBreakdown(nps(Array(11).fill(0))).score).toBeNull();
  });
});

describe("median", () => {
  it("nombre impair et pair de réponses", () => {
    expect(
      median([
        { value: 3, count: 1 },
        { value: 7, count: 1 },
        { value: 9, count: 1 },
      ]),
    ).toBe(7);
    expect(
      median([
        { value: 6, count: 2 },
        { value: 9, count: 2 },
      ]),
    ).toBe(7.5);
    expect(median([])).toBeNull();
  });
});

describe("headline", () => {
  it("réponse dominante, NPS signé, moyenne ou réponses libres", () => {
    expect(headline(question({ answered: 2, options: [{ key: "a", label: "Oui", count: 2 }] }))).toBe("Oui · 100 %");
    expect(
      headline(
        question({ type: "nps", answered: 2, average: 9.5, distribution: nps([0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1]) }),
      ),
    ).toBe("NPS +100 · moyenne 9,5");
    expect(headline(question({ type: "number", answered: 3, average: 12.25 }))).toBe("Moyenne 12,3");
    expect(headline(question({ type: "long_text", answered: 3 }))).toBe("Réponses libres");
    expect(headline(question({ answered: 0 }))).toBe("Aucune réponse");
    // Égalité en tête : on ne désigne pas arbitrairement une « réponse dominante ».
    expect(
      headline(
        question({
          answered: 2,
          options: [
            { key: "a", label: "A", count: 1 },
            { key: "b", label: "B", count: 1 },
            { key: "c", label: "C", count: 0 },
          ],
        }),
      ),
    ).toBe("2 réponses à égalité · 50 % chacune");
  });
});

describe("leaders", () => {
  it("réponses en tête, ex æquo compris, jamais une réponse à zéro", () => {
    const rows = optionRows({
      answered: 2,
      options: [
        { key: "a", label: "A", count: 1 },
        { key: "b", label: "B", count: 1 },
        { key: "c", label: "C", count: 0 },
      ],
    });
    expect(leaders(rows).map((row) => row.key)).toEqual(["a", "b"]);
    expect(leaders(optionRows({ answered: 0, options: [{ key: "a", label: "A", count: 0 }] }))).toEqual([]);
  });
});
