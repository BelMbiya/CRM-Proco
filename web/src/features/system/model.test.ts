import { describe, expect, it } from "vitest";

import { formatBytes, overallMessage, parseRange, toRangeSearchParams } from "./model";

describe("plage des courbes (URL)", () => {
  it("lit la plage et retombe sur 24 h pour toute valeur inconnue", () => {
    expect(parseRange(new URLSearchParams("plage=7j"))).toBe("7d");
    expect(parseRange(new URLSearchParams(""))).toBe("24h");
    expect(parseRange(new URLSearchParams("plage=30j"))).toBe("24h");
    expect(parseRange(new URLSearchParams("plage=<script>"))).toBe("24h");
  });

  it("n'écrit dans l'URL que ce qui diffère du défaut", () => {
    expect(toRangeSearchParams("24h").toString()).toBe("");
    expect(toRangeSearchParams("7d").toString()).toBe("plage=7j");
  });
});

describe("message global", () => {
  const check = (status: "ok" | "warning" | "critical") => ({ status });

  it("résume incidents et points d'attention, au singulier comme au pluriel", () => {
    expect(overallMessage({ checks: [check("ok")] as never })).toBe("Tous les services fonctionnent normalement.");
    expect(overallMessage({ checks: [check("warning")] as never })).toBe("1 point d'attention.");
    expect(overallMessage({ checks: [check("critical"), check("critical"), check("warning")] as never })).toBe(
      "2 incidents en cours, 1 point d'attention.",
    );
  });
});

describe("tailles", () => {
  it("formate en unités françaises", () => {
    expect(formatBytes(512)).toBe("512 o");
    expect(formatBytes(1536)).toBe("1,5 Ko");
    expect(formatBytes(5 * 1024 ** 3)).toBe("5 Go");
    expect(formatBytes(null)).toBe("—");
  });
});
