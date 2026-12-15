import { type NextRequest, NextResponse } from "next/server";

import { API_ORIGIN, API_URL, realtimeOrigin } from "@/lib/env";
import { sameOriginProxyRedirect } from "@/lib/navigation/same-origin-redirect";
import { log } from "@/lib/observability/logger";
import { REQUEST_ID_HEADER, resolveRequestId } from "@/lib/observability/request-id";
import { buildContentSecurityPolicy } from "@/lib/security/csp";

/**
 * Proxy (ex-middleware) : pose la CSP avec un nonce unique par requête, et l'identifiant de
 * corrélation (X-Request-Id) repris par les logs du serveur Next.js (US-4.2).
 * Next.js lit le nonce dans l'en-tête et l'applique à ses propres scripts.
 *
 * Aucune décision d'autorisation n'est prise ici : l'API est seule juge (cf. CVE-2025-29927).
 */
export function proxy(request: NextRequest) {
  // Même origine : une page ouverte sans passer par Nginx (ex. localhost:3000) n'aurait pas d'API.
  // Adresse réellement demandée (en-tête Host) : en développement, nextUrl porte toujours le port de Next.
  const requested = new URL(
    `${request.nextUrl.pathname}${request.nextUrl.search}`,
    `${request.nextUrl.protocol}//${request.headers.get("host") ?? request.nextUrl.host}`,
  );
  const viaProxy = sameOriginProxyRedirect(requested, API_URL === "", process.env.PORT ?? "3000");
  if (viaProxy) return NextResponse.redirect(viaProxy, 307);

  const nonce = Buffer.from(crypto.randomUUID()).toString("base64");
  const csp = buildContentSecurityPolicy({
    nonce,
    apiOrigin: API_ORIGIN,
    realtimeOrigin: realtimeOrigin(),
    isDev: process.env.NODE_ENV === "development",
  });

  const requestId = resolveRequestId(request.headers.get(REQUEST_ID_HEADER));
  const requestHeaders = new Headers(request.headers);
  requestHeaders.set(REQUEST_ID_HEADER, requestId);
  requestHeaders.set("x-nonce", nonce);
  requestHeaders.set("Content-Security-Policy", csp);

  const response = NextResponse.next({ request: { headers: requestHeaders } });
  response.headers.set("Content-Security-Policy", csp);
  response.headers.set(REQUEST_ID_HEADER, requestId);

  // Une ligne par page servie en production (chemin sans query string : données personnelles).
  if (process.env.NODE_ENV === "production") {
    log.info("page.request", { request_id: requestId, method: request.method, path: request.nextUrl.pathname });
  }

  return response;
}

export const config = {
  matcher: [
    {
      source: "/((?!_next/static|_next/image|favicon.ico|images/|videos/).*)",
      missing: [
        { type: "header", key: "next-router-prefetch" },
        { type: "header", key: "purpose", value: "prefetch" },
      ],
    },
  ],
};
