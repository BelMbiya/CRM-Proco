import type { Instrumentation } from "next";

import { log } from "@/lib/observability/logger";
import { REQUEST_ID_HEADER } from "@/lib/observability/request-id";

/**
 * Erreurs serveur de Next.js (rendu, actions, gestionnaires de route) : une ligne JSON corrélée
 * par l'identifiant de requête posé dans src/proxy.ts. Le chemin est journalisé sans query string.
 */
export const onRequestError: Instrumentation.onRequestError = (error, request, context) => {
  const header = request.headers[REQUEST_ID_HEADER];

  log.error("next.request_error", {
    request_id: Array.isArray(header) ? header[0] : header,
    method: request.method,
    path: request.path.split("?")[0],
    route: context.routePath,
    route_type: context.routeType,
    digest: (error as { digest?: unknown }).digest,
    error,
  });
};
