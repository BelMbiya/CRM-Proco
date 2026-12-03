import { describe, expect, it } from "vitest";

import {
  DEFAULT_CUSTOMER_FILTERS,
  parseCustomerFilters,
  toCustomerApiQuery,
  toCustomerSearchParams,
  withCustomerFilter,
} from "./filters";
import { looksLikePhone, primaryPhone } from "./model";

describe("filtres clients", () => {
  it("lit l'URL et retombe sur les valeurs par défaut si elle est trafiquée", () => {
    expect(parseCustomerFilters(new URLSearchParams("q=Kabongo&page=3"))).toEqual({ search: "Kabongo", page: 3 });
    expect(parseCustomerFilters(new URLSearchParams("page=-4"))).toEqual(DEFAULT_CUSTOMER_FILTERS);
    expect(parseCustomerFilters(new URLSearchParams("page=abc"))).toEqual(DEFAULT_CUSTOMER_FILTERS);
  });

  it("n'écrit dans l'URL que ce qui diffère du défaut", () => {
    expect(toCustomerSearchParams(DEFAULT_CUSTOMER_FILTERS).toString()).toBe("");
    expect(toCustomerSearchParams({ search: "081", page: 2 }).toString()).toBe("q=081&page=2");
  });

  it("revient à la page 1 quand la recherche change", () => {
    expect(withCustomerFilter({ search: "a", page: 4 }, { search: "b" })).toEqual({ search: "b", page: 1 });
    expect(withCustomerFilter({ search: "a", page: 4 }, { page: 5 })).toEqual({ search: "a", page: 5 });
  });

  it("n'envoie pas de recherche vide à l'API", () => {
    expect(toCustomerApiQuery({ search: "   ", page: 1 })).not.toHaveProperty("filter[search]");
    expect(toCustomerApiQuery({ search: " Mamie ", page: 1 })).toMatchObject({ "filter[search]": "Mamie" });
  });
});

describe("modèle client", () => {
  it.each(["0812345678", "+243 81 234 5678", "00243812345678", "(081) 234-56-78"])("reconnaît %s", (value) => {
    expect(looksLikePhone(value)).toBe(true);
  });

  it.each(["", "081", "abc12345678", "0812345678; DROP"])("rejette %s", (value) => {
    expect(looksLikePhone(value)).toBe(false);
  });

  it("désigne le numéro principal, à défaut le premier", () => {
    const a = { number: "+1", display: "+1", is_primary: false };
    const b = { number: "+2", display: "+2", is_primary: true };

    expect(primaryPhone({ phones: [a, b] })).toBe(b);
    expect(primaryPhone({ phones: [a] })).toBe(a);
    expect(primaryPhone({ phones: [] })).toBeUndefined();
  });
});
