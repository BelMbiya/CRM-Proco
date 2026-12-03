import { z } from "zod";

/**
 * Filtres de la liste des utilisateurs. L'URL est la source de vérité : vue partageable par lien,
 * bouton « retour » cohérent, rechargement sans perte. Toute valeur inconnue (lien modifié à la main)
 * retombe sur la valeur par défaut au lieu de provoquer une erreur.
 */
export const USER_ROLES = ["super-admin", "admin", "supervisor", "agent", "quality"] as const;
export const USER_STATUSES = ["active", "inactive", "invited"] as const;
export const USER_SORTS = [
  "name",
  "-name",
  "username",
  "-username",
  "email",
  "-email",
  "created_at",
  "-created_at",
  "last_login_at",
  "-last_login_at",
] as const;

export type UserRoleFilter = (typeof USER_ROLES)[number];
export type UserStatusFilter = (typeof USER_STATUSES)[number];
export type UserSort = (typeof USER_SORTS)[number];

export type UserFilters = {
  search: string;
  role: UserRoleFilter | null;
  status: UserStatusFilter | null;
  sort: UserSort;
  page: number;
};

export const PER_PAGE = 25;
const MAX_SEARCH = 100;

export const DEFAULT_FILTERS: UserFilters = { search: "", role: null, status: null, sort: "name", page: 1 };

const schema = z.object({
  search: z.string().max(MAX_SEARCH).catch(""),
  role: z.enum(USER_ROLES).nullable().catch(null),
  status: z.enum(USER_STATUSES).nullable().catch(null),
  sort: z.enum(USER_SORTS).catch(DEFAULT_FILTERS.sort),
  page: z.coerce.number().int().min(1).max(10_000).catch(1),
});

export function parseUserFilters(params: URLSearchParams): UserFilters {
  return schema.parse({
    search: (params.get("q") ?? "").slice(0, MAX_SEARCH),
    role: params.get("role"),
    status: params.get("status"),
    sort: params.get("sort") ?? DEFAULT_FILTERS.sort,
    page: params.get("page") ?? 1,
  });
}

export function toSearchParams(filters: UserFilters): URLSearchParams {
  const params = new URLSearchParams();

  // Saisie conservée telle quelle (espaces compris) : nettoyée seulement pour l'appel API.
  if (filters.search !== "") params.set("q", filters.search);
  if (filters.role) params.set("role", filters.role);
  if (filters.status) params.set("status", filters.status);
  if (filters.sort !== DEFAULT_FILTERS.sort) params.set("sort", filters.sort);
  if (filters.page !== 1) params.set("page", String(filters.page));

  return params;
}

/** Change un ou plusieurs filtres ; tout changement autre que la page revient à la page 1. */
export function withFilter(filters: UserFilters, patch: Partial<UserFilters>): UserFilters {
  const pageOnly = Object.keys(patch).every((key) => key === "page");

  return { ...filters, ...patch, page: pageOnly ? (patch.page ?? filters.page) : 1 };
}

export function toApiQuery(filters: UserFilters) {
  const search = filters.search.trim();

  return {
    ...(search !== "" && { "filter[search]": search }),
    ...(filters.role && { "filter[role]": filters.role }),
    ...(filters.status && { "filter[status]": filters.status }),
    sort: filters.sort,
    page: filters.page,
    per_page: PER_PAGE,
  };
}
