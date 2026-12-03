import { describe, expect, it } from "vitest";

import { AA_NORMAL_TEXT, contrastRatio, isHexColor } from "./color";

describe("contraste WCAG", () => {
  it("donne 21:1 pour noir sur blanc et 1:1 pour une couleur sur elle-même", () => {
    expect(contrastRatio("#000000", "#FFFFFF")).toBeCloseTo(21, 5);
    expect(contrastRatio("#1D4ED8", "#1D4ED8")).toBeCloseTo(1, 5);
  });

  it("valide le bleu par défaut et refuse un jaune clair avec du texte blanc", () => {
    expect(contrastRatio("#FFFFFF", "#1D4ED8")).toBeGreaterThanOrEqual(AA_NORMAL_TEXT);
    expect(contrastRatio("#FFFFFF", "#FACC15")).toBeLessThan(AA_NORMAL_TEXT);
  });

  it("ne reconnaît que le format #RRGGBB", () => {
    expect(isHexColor("#1d4ed8")).toBe(true);
    expect(isHexColor("1d4ed8")).toBe(false);
    expect(isHexColor("#fff")).toBe(false);
    expect(isHexColor("red;background:url(x)")).toBe(false);
  });
});
