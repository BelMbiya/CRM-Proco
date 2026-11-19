import { API_URL } from "@/lib/env";

import { ApiError } from "./errors";

/**
 * Protection CSRF de Sanctum (mode SPA) :
 *  - l'API pose le cookie lisible `XSRF-TOKEN` (le cookie de session, lui, reste HttpOnly) ;
 *  - chaque requête renvoie sa valeur dans l'en-tête `X-XSRF-TOKEN`.
 * Un site tiers ne peut pas lire ce cookie, donc ne peut pas forger l'en-tête.
 */
export const XSRF_COOKIE = "XSRF-TOKEN";
export const XSRF_HEADER = "X-XSRF-TOKEN";

export function readCookie(name: string): string | null {
  if (typeof document === "undefined") return null;

  const prefix = `${name}=`;
  const entry = document.cookie.split("; ").find((cookie) => cookie.startsWith(prefix));

  return entry ? decodeURIComponent(entry.slice(prefix.length)) : null;
}

let inflight: Promise<void> | null = null;

/**
 * Obtient un nouveau jeton CSRF. Un seul appel réseau à la fois : si plusieurs requêtes
 * reçoivent un 419 simultanément, elles attendent toutes le même rafraîchissement.
 */
export function refreshCsrfCookie(): Promise<void> {
  inflight ??= fetch(`${API_URL}/sanctum/csrf-cookie`, { credentials: "include" })
    .then(() => undefined)
    // Coupure réseau : même erreur typée que pour toute autre requête (message lisible pour l'agent).
    .catch(() => {
      throw ApiError.network();
    })
    .finally(() => {
      inflight = null;
    });

  return inflight;
}

export async function ensureCsrfCookie(): Promise<void> {
  if (!readCookie(XSRF_COOKIE)) {
    await refreshCsrfCookie();
  }
}
