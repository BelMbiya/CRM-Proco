import { z } from "zod";

/**
 * Filtres de la liste des clients, portés par l'URL (lien partageable, retour arrière cohérent).
 */
export type CustomerFilters = { search: string; page: number };

export const CUSTOMERS_PER_PAGE = 25;
const MAX_SEARCH = 160;

export const DEFAULT_CUSTOMER_FILTERS: CustomerFilters = { search: "", page: 1 };

const schema = z.object({
  search: z.string().max(MAX_SEARCH).catch(""),
  page: z.coerce.number().int().min(1).max(10_000).catch(1),
});

export function parseCustomerFilters(params: URLSearchParams): CustomerFilters {
  return schema.parse({ search: (params.get("q") ?? "").slice(0, MAX_SEARCH), page: params.get("page") ?? 1 });
}

export function toCustomerSearchParams(filters: CustomerFilters): URLSearchParams {
  const params = new URLSearchParams();

  if (filters.search !== "") params.set("q", filters.search);
  if (filters.page !== 1) params.set("page", String(filters.page));

  return params;
}

/** Une nouvelle recherche revient à la première page. */
export function withCustomerFilter(filters: CustomerFilters, patch: Partial<CustomerFilters>): CustomerFilters {
  return { ...filters, ...patch, page: "search" in patch ? 1 : (patch.page ?? filters.page) };
}

export function toCustomerApiQuery(filters: CustomerFilters) {
  const search = filters.search.trim();

  return {
    ...(search !== "" && { "filter[search]": search }),
    page: filters.page,
    per_page: CUSTOMERS_PER_PAGE,
  };
}
