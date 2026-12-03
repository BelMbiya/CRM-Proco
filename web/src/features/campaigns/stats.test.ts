import { describe, expect, it } from "vitest";

import {
  formatRate,
  matchesSearch,
  parseStatsFilters,
  rate,
  sortStats,
  toStatsQuery,
  toStatsSearchParams,
} from "./stats";

const ULID = "01m869xvtsebh2pzg9fs6q3466";
const parse = (query: string) => parseStatsFilters(new URLSearchParams(query));

describe("filtres des statistiques", () => {
  it("7 jours par défaut, absent de l'URL", () => {
    expect(parse("").period).toBe("7j");
    expect(toStatsSearchParams(parse("")).toString()).toBe("");
  });

  it.each(["periode=jour", `periode=mois&campagne=${ULID}`, `agent=${ULID}&equipe=${ULID}`])(
    "aller-retour fidèle : %s",
    (query) => {
      expect(parse(toStatsSearchParams(parse(query)).toString())).toEqual(parse(query));
    },
  );

  it("« aujourd'hui » reste explicite dans l'URL et n'envoie aucune date (fuseau du serveur)", () => {
    expect(toStatsSearchParams(parse("periode=jour")).get("periode")).toBe("jour");
    expect(toStatsQuery(parse("periode=jour"))).toEqual({});
  });

  it("compose la requête", () => {
    expect(toStatsQuery(parse(`campagne=${ULID.toUpperCase()}`), new Date(2026, 11, 1))).toEqual({
      from: "2026-11-25",
      to: "2026-12-01",
      campaign: ULID,
    });
  });

  it.each(["campagne=1' OR 1=1", "campagne=<script>", "agent=42", "equipe="])("🛡️ ignore %s", (query) => {
    expect(parse(query)).toEqual(parse(""));
  });
});

describe("taux", () => {
  it("sans appel : pas de taux plutôt que 0 %", () => {
    expect(rate(0, 0)).toBeNull();
    expect(formatRate(0, 0)).toBe("—");
    expect(formatRate(0, 4)).toBe("0 %");
    expect(formatRate(1, 3)).toBe("33 %");
  });
});

describe("tri", () => {
  const rows = [
    { name: "Zoé", value: 2 },
    { name: "Élise", value: 2 },
    { name: "Marc", value: null },
    { name: "Awa", value: 5 },
  ];
  const names = (value: ((row: (typeof rows)[number]) => number | null) | null, direction: "asc" | "desc") =>
    sortStats(rows, value, direction).map((row) => row.name);

  it("par valeur, égalité départagée par le nom, sans valeur en dernier dans les deux sens", () => {
    expect(names((row) => row.value, "desc")).toEqual(["Awa", "Élise", "Zoé", "Marc"]);
    expect(names((row) => row.value, "asc")).toEqual(["Élise", "Zoé", "Awa", "Marc"]);
  });

  it("par nom, sans modifier l'entrée", () => {
    expect(names(null, "asc")).toEqual(["Awa", "Élise", "Marc", "Zoé"]);
    expect(rows[0]?.name).toBe("Zoé");
  });
});

describe("recherche", () => {
  it.each([
    ["elise", true],
    ["KABONGO  él", true],
    ["  ", true],
    ["kab lise", true],
    ["awa", false],
    ["(", false],
  ])("« %s » → %s", (search, expected) => {
    expect(matchesSearch("Élise Kabongo", search)).toBe(expected);
  });
});
