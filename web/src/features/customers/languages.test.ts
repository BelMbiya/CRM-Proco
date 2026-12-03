import { describe, expect, it } from "vitest";

import { DEFAULT_LANGUAGES, languageLabel, languagesProblem, matchLanguage, sanitizeLanguages } from "./languages";

const LANGUAGES = [...DEFAULT_LANGUAGES, { code: "kg", label: "Kikongo" }];

describe("langues de l'entreprise", () => {
  it("garde une liste valide telle quelle", () => {
    expect(sanitizeLanguages(LANGUAGES)).toEqual(LANGUAGES);
  });

  it("🛡️ écarte les entrées mal formées ou en double, et retombe sur la liste par défaut si rien ne reste", () => {
    expect(
      sanitizeLanguages([
        { code: "fr", label: "Français" },
        { code: "fr", label: "French" },
        { code: "<script>", label: "x" },
        { code: "ln", label: "  " },
        null,
        "sw",
      ]),
    ).toEqual([{ code: "fr", label: "Français" }]);
    expect(sanitizeLanguages("n'importe quoi")).toEqual(DEFAULT_LANGUAGES);
    expect(sanitizeLanguages([])).toEqual(DEFAULT_LANGUAGES);
  });

  it("donne le libellé d'un code, ou le code d'une langue retirée depuis", () => {
    expect(languageLabel(LANGUAGES, "ln")).toBe("Lingala");
    expect(languageLabel(LANGUAGES, "de")).toBe("de");
    expect(languageLabel(LANGUAGES, null)).toBeNull();
  });

  it("reconnaît la langue d'un libellé de choix, sans tenir compte des accents ni de la casse", () => {
    expect(matchLanguage(LANGUAGES, "Français")).toBe("fr");
    expect(matchLanguage(LANGUAGES, " francais ")).toBe("fr");
    expect(matchLanguage(LANGUAGES, "SWAHILI")).toBe("sw");
    expect(matchLanguage(LANGUAGES, "kg")).toBe("kg");
    expect(matchLanguage(LANGUAGES, "Autre")).toBeNull();
    expect(matchLanguage(LANGUAGES, "")).toBeNull();
  });
});

describe("édition de la liste (paramètres)", () => {
  it("accepte une liste valide, refuse vide, doublon, code ou libellé invalide", () => {
    expect(languagesProblem(LANGUAGES)).toBeNull();
    expect(languagesProblem([])).toMatch(/au moins une/);
    expect(languagesProblem([...LANGUAGES, { code: "fr", label: "French" }])).toMatch(/deux fois/);
    expect(languagesProblem([{ code: "FR", label: "Français" }])).toMatch(/minuscules/);
    expect(languagesProblem([{ code: "fr", label: " " }])).toMatch(/Libellé/);
  });
});
