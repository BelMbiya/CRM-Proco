/**
 * Identifiant de corrélation partagé avec l'API (en-tête X-Request-Id) : UUID généré par le front,
 * ULID généré par l'API. Toute autre valeur entrante est rejetée (pas d'injection dans les logs).
 */
export const REQUEST_ID_HEADER = "x-request-id";

const ACCEPTED = /^(?:[0-9A-HJKMNP-TV-Z]{26}|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/i;

export function isAcceptableRequestId(value: string | null | undefined): value is string {
  return typeof value === "string" && ACCEPTED.test(value);
}

export function resolveRequestId(incoming: string | null | undefined): string {
  return isAcceptableRequestId(incoming) ? incoming : crypto.randomUUID();
}
