import type { NextConfig } from "next";

/**
 * En-têtes de sécurité statiques. La CSP (avec nonce par requête) est posée par src/proxy.ts.
 *
 * `cacheComponents` (Partial Prerendering) est volontairement désactivé : il est incompatible
 * avec une CSP à nonce, exigée par US-0.11. Le CRM étant entièrement derrière une authentification,
 * le prérendu statique n'apporte presque rien, alors que la CSP stricte neutralise les XSS.
 */
const isProduction = process.env.NODE_ENV === "production";

const securityHeaders = [
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "no-referrer" },
  { key: "Cross-Origin-Opener-Policy", value: "same-origin" },
  {
    key: "Permissions-Policy",
    value: "camera=(), microphone=(), geolocation=(), payment=(), usb=()",
  },
  ...(isProduction ? [{ key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" }] : []),
];

const nextConfig: NextConfig = {
  poweredByHeader: false,
  // Développement servi derrière Nginx à l'adresse du poste (deploy/local) : autorise ses ressources /_next
  // pour les adresses déclarées par start-web.ps1 (IP du poste, séparées par des virgules).
  allowedDevOrigins: (process.env.CRM_DEV_ORIGINS ?? "")
    .split(",")
    .map((origin) => origin.trim())
    .filter(Boolean),
  reactStrictMode: true,
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  async headers() {
    return [{ source: "/:path*", headers: securityHeaders }];
  },
};

export default nextConfig;
