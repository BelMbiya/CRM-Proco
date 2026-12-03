import { describe, expect, it } from "vitest";

import { DEFAULT_FILTERS, parseUserFilters, toApiQuery, toSearchParams, withFilter } from "./filters";

describe("filtres de la liste des utilisateurs", () => {
  it("applique les valeurs par défaut sur une URL vide", () => {
    expect(parseUserFilters(new URLSearchParams())).toEqual(DEFAULT_FILTERS);
  });

  it("lit une URL complète", () => {
    const filters = parseUserFilters(
      new URLSearchParams({ q: "diallo", role: "agent", status: "invited", sort: "-created_at", page: "3" }),
    );

    expect(filters).toEqual({ search: "diallo", role: "agent", status: "invited", sort: "-created_at", page: 3 });
  });

  it("🛡️ ignore les valeurs inconnues ou invalides (lien modifié à la main)", () => {
    const filters = parseUserFilters(
      new URLSearchParams({ role: "dieu", status: "supprimé", sort: "password", page: "-4", q: "x".repeat(200) }),
    );

    expect(filters.role).toBeNull();
    expect(filters.status).toBeNull();
    expect(filters.sort).toBe(DEFAULT_FILTERS.sort);
    expect(filters.page).toBe(1);
    expect(filters.search.length).toBeLessThanOrEqual(100);
  });

  it("n'écrit dans l'URL que ce qui diffère des valeurs par défaut", () => {
    expect(toSearchParams(DEFAULT_FILTERS).toString()).toBe("");
    expect(toSearchParams({ ...DEFAULT_FILTERS, role: "agent", page: 2 }).toString()).toBe("role=agent&page=2");
  });

  it("conserve la saisie telle quelle dans l'URL (espace final pendant la frappe)", () => {
    expect(toSearchParams({ ...DEFAULT_FILTERS, search: "awa " }).get("q")).toBe("awa ");
  });

  it("revient à la page 1 quand un filtre change", () => {
    const onPage3 = { ...DEFAULT_FILTERS, page: 3 };

    expect(withFilter(onPage3, { status: "inactive" })).toEqual({ ...DEFAULT_FILTERS, status: "inactive", page: 1 });
    expect(withFilter(onPage3, { page: 4 }).page).toBe(4);
  });

  it("traduit les filtres au format de l'API", () => {
    expect(toApiQuery({ search: "  awa ", role: "agent", status: null, sort: "name", page: 2 })).toEqual({
      "filter[search]": "awa",
      "filter[role]": "agent",
      sort: "name",
      page: 2,
      per_page: 25,
    });
  });
});
