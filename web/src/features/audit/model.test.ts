import { describe, expect, it } from "vitest";

import { DEFAULT_AUDIT_FILTERS, changeRows, parseAuditFilters, toAuditApiQuery, toAuditSearchParams } from "./model";

describe("filtres du journal d'audit", () => {
  it("lit une URL complète", () => {
    expect(
      parseAuditFilters(
        new URLSearchParams({
          action: "auth.*",
          from: "2026-11-01",
          to: "2026-11-19",
          actor: "01m7spqb0xbg6w56n5xh6z5sb9",
        }),
      ),
    ).toEqual({ action: "auth.*", from: "2026-11-01", to: "2026-11-19", actor: "01m7spqb0xbg6w56n5xh6z5sb9" });
  });

  it("🛡️ ignore les valeurs invalides", () => {
    expect(
      parseAuditFilters(
        new URLSearchParams({ action: "x".repeat(150), from: "hier", to: "2026-13-45", actor: "<script>" }),
      ),
    ).toEqual(DEFAULT_AUDIT_FILTERS);
  });

  it("n'écrit que les filtres renseignés", () => {
    expect(toAuditSearchParams(DEFAULT_AUDIT_FILTERS).toString()).toBe("");
    expect(toAuditSearchParams({ ...DEFAULT_AUDIT_FILTERS, action: "user.*" }).toString()).toBe("action=user.*");
  });

  it("inclut toute la journée de fin dans la période", () => {
    const query = toAuditApiQuery({ action: null, actor: null, from: "2026-11-01", to: "2026-11-19" });

    expect(new Date(query["filter[from]"]!).getTime()).toBe(new Date(2026, 10, 1, 0, 0, 0).getTime());
    expect(new Date(query["filter[to]"]!).getTime()).toBe(new Date(2026, 10, 19, 23, 59, 59, 999).getTime());
  });
});

describe("vue avant / après", () => {
  it("aligne les champs modifiés, ajoutés et retirés", () => {
    expect(changeRows({ before: { role: "agent", name: "A" }, after: { role: "supervisor", email: "x@y.z" } })).toEqual(
      [
        { field: "email", before: undefined, after: "x@y.z" },
        { field: "name", before: "A", after: undefined },
        { field: "role", before: "agent", after: "supervisor" },
      ],
    );
  });

  it("gère l'absence d'un des deux états", () => {
    expect(changeRows({ after: { name: "B" } })).toEqual([{ field: "name", before: undefined, after: "B" }]);
  });

  it("🛡️ renvoie une liste vide pour une donnée absente ou mal formée", () => {
    expect(changeRows(null)).toEqual([]);
    expect(changeRows([])).toEqual([]);
    expect(changeRows("texte")).toEqual([]);
    expect(changeRows({ before: "pas un objet" })).toEqual([]);
  });
});
