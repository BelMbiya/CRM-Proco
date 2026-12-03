import { type NextRequest, NextResponse } from "next/server";

import { API_URL, realtimeOrigin } from "@/lib/env";
import { buildContentSecurityPolicy } from "@/lib/security/csp";

/**
 * Proxy (ex-middleware) : pose la CSP avec un nonce unique par requête.
 * Next.js lit le nonce dans l'en-tête et l'applique à ses propres scripts.
 *
 * Aucune décision d'autorisation n'est prise ici : l'API est seule juge (cf. CVE-2025-29927).
 */
export function proxy(request: NextRequest) {
  const nonce = Buffer.from(crypto.randomUUID()).toString("base64");
  const csp = buildContentSecurityPolicy({
    nonce,
    apiOrigin: new URL(API_URL).origin,
    realtimeOrigin: realtimeOrigin(),
    isDev: process.env.NODE_ENV === "development",
  });

  const requestHeaders = new Headers(request.headers);
  requestHeaders.set("x-nonce", nonce);
  requestHeaders.set("Content-Security-Policy", csp);

  const response = NextResponse.next({ request: { headers: requestHeaders } });
  response.headers.set("Content-Security-Policy", csp);

  return response;
}

export const config = {
  matcher: [
    {
      source: "/((?!_next/static|_next/image|favicon.ico|images/).*)",
      missing: [
        { type: "header", key: "next-router-prefetch" },
        { type: "header", key: "purpose", value: "prefetch" },
      ],
    },
  ],
};
