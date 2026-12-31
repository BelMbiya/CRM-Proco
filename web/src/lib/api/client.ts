import createClient, { type Middleware } from "openapi-fetch";

import { API_URL } from "@/lib/env";
import { REQUEST_ID_HEADER } from "@/lib/observability/request-id";
import { randomUuid } from "@/lib/uuid";

import { XSRF_COOKIE, XSRF_HEADER, ensureCsrfCookie, readCookie, refreshCsrfCookie } from "./csrf";
import { ApiError } from "./errors";
import type { paths } from "./schema";

/**
 * Client HTTP unique et typé (Adapter / Gateway) : les chemins, paramètres et réponses
 * viennent de l'OpenAPI généré depuis l'API (`npm run api:types`). Un champ renommé côté API
 * casse la compilation du front.
 *
 * Responsabilités centralisées ici, jamais dans les écrans :
 *  - cookies de session (credentials: include) + jeton CSRF ;
 *  - relance unique après un 419 (jeton CSRF expiré) ;
 *  - identifiant de requête (X-Request-Id) pour corréler l'appel avec les logs de l'API ;
 *  - conversion des erreurs RFC 9457 en ApiError (voir unwrap).
 */
const RETRY_MARKER = "X-CRM-Retried";
const SAFE_METHODS = new Set(["GET", "HEAD", "OPTIONS"]);

const pendingBodies = new WeakMap<Request, Request>();

const sanctum: Middleware = {
  async onRequest({ request }) {
    if (!SAFE_METHODS.has(request.method)) {
      await ensureCsrfCookie();
    }

    const token = readCookie(XSRF_COOKIE);
    if (token) request.headers.set(XSRF_HEADER, token);
    request.headers.set("Accept", "application/json");
    if (!request.headers.has(REQUEST_ID_HEADER)) request.headers.set(REQUEST_ID_HEADER, randomUuid());

    // Copie conservée pour pouvoir rejouer le corps de la requête après un 419.
    pendingBodies.set(request, request.clone());

    return request;
  },

  async onResponse({ request, response }) {
    const original = pendingBodies.get(request);
    pendingBodies.delete(request);

    if (response.status !== 419 || !original || request.headers.has(RETRY_MARKER)) {
      return response;
    }

    await refreshCsrfCookie();

    const headers = new Headers(original.headers);
    headers.set(RETRY_MARKER, "1");
    const token = readCookie(XSRF_COOKIE);
    if (token) headers.set(XSRF_HEADER, token);

    return fetch(new Request(original, { headers }));
  },
};

export const api = createClient<paths>({
  baseUrl: `${API_URL}/v1`,
  credentials: "include",
  // Résolu à chaque appel : permet de remplacer fetch dans les tests.
  fetch: (request) => globalThis.fetch(request),
});

api.use(sanctum);

type FetchResult<T> = { data?: T; error?: unknown; response: Response };

/**
 * Attend une réponse de l'API et renvoie ses données, ou lève une ApiError exploitable
 * (statut, type, erreurs par champ, Retry-After). Une coupure réseau devient ApiError « network ».
 */
export async function unwrap<T>(request: Promise<FetchResult<T>>): Promise<T> {
  let result: FetchResult<T>;

  try {
    result = await request;
  } catch {
    throw ApiError.network();
  }

  if (!result.response.ok) {
    throw ApiError.fromProblem(result.response, result.error);
  }

  return result.data as T;
}
