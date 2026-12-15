import { describe, expect, it } from "vitest";

import { above, columnStats, type DataRow, isEmptyRow, sortRows, toCsv } from "./chart-data";

const rows: DataRow[] = [
  { id: "1", period: "08:00", values: { requests: 0, p95: null } },
  { id: "2", period: "08:05", values: { requests: 12, p95: 180 } },
  { id: "3", period: "08:10", values: { requests: 30, p95: 420 } },
  { id: "4", period: "08:15", values: { requests: 4, p95: 90 } },
];

describe("columnStats", () => {
  it("total, moyenne des tranches mesurées, pic et creux avec leur période", () => {
    expect(columnStats(rows, "requests")).toEqual({
      measured: 4,
      total: 46,
      average: 11.5,
      peak: { value: 30, period: "08:10" },
      low: { value: 0, period: "08:00" },
    });
  });

  it("ignore les tranches sans mesure (null) : jamais comptées comme 0", () => {
    const stats = columnStats(rows, "p95");
    expect(stats.measured).toBe(3);
    expect(stats.average).toBe(230);
    expect(stats.low).toEqual({ value: 90, period: "08:15" });
  });

  it("série vide : aucune moyenne ni pic", () => {
    expect(columnStats([], "requests")).toEqual({ measured: 0, total: 0, average: null, peak: null, low: null });
  });
});

describe("tranches", () => {
  it("vide = sans valeur ou uniquement des zéros", () => {
    expect(isEmptyRow(rows[0]!, ["requests", "p95"])).toBe(true);
    expect(isEmptyRow(rows[1]!, ["requests", "p95"])).toBe(false);
  });

  it("compte les tranches au-dessus de l'objectif", () => {
    expect(above(rows, "p95", 200)).toBe(1);
  });

  it("tri par valeur décroissante, absences en dernier ; par période dans les deux sens", () => {
    expect(sortRows(rows, { by: "p95", direction: "desc" }).map((row) => row.id)).toEqual(["3", "2", "4", "1"]);
    expect(sortRows(rows, { by: "period", direction: "desc" }).map((row) => row.id)).toEqual(["4", "3", "2", "1"]);
  });
});

describe("toCsv", () => {
  it("format français : « ; », virgule décimale, BOM, cellule vide pour une absence", () => {
    const csv = toCsv(
      [
        { key: "requests", label: "Requêtes", format: String },
        { key: "p95", label: "p95 (ms)", format: String },
      ],
      [{ id: "1", period: "lundi 08:00", values: { requests: 3, p95: 182.456 } }, rows[0]!],
      "Période",
    );
    expect(csv).toBe(String.fromCharCode(0xfeff) + "Période;Requêtes;p95 (ms)\r\nlundi 08:00;3;182,46\r\n08:00;0;\r\n");
  });

  it("🛡️ neutralise une formule et protège les séparateurs", () => {
    const csv = toCsv([{ key: "v", label: '=HYPERLINK("x")', format: String }], [], 'A;"B"');
    expect(csv).toContain('"A;""B"""');
    expect(csv).toContain(`"'=HYPERLINK(""x"")"`);
  });
});
