/**
 * Configuration publique du front. `NEXT_PUBLIC_*` est inliné au build : la valeur doit
 * être lue littéralement (process.env.NEXT_PUBLIC_API_URL) pour être remplacée.
 */
function resolveApiUrl(): string {
  const value = process.env.NEXT_PUBLIC_API_URL;

  if (value) {
    return value.replace(/\/+$/, "");
  }

  if (process.env.NODE_ENV === "production") {
    throw new Error("NEXT_PUBLIC_API_URL est obligatoire en production.");
  }

  return "http://localhost:8000";
}

/** Origine publique de l'API Laravel (sans /v1), vue par le navigateur. */
export const API_URL = resolveApiUrl();

/**
 * Origine de l'API vue par le serveur Next (réseau interne en production).
 * Utilisée uniquement côté serveur (ex. marque de l'instance au rendu).
 */
export const API_INTERNAL_URL = (process.env.API_INTERNAL_URL ?? API_URL).replace(/\/+$/, "");

export type RealtimeConfig = { key: string; host: string; port: number; scheme: "http" | "https" };

/**
 * Temps réel (Reverb). Facultatif : sans clé, l'application reste fonctionnelle et se rafraîchit
 * périodiquement. La clé est PUBLIQUE (identifie l'application) ; le secret reste côté API.
 */
function resolveRealtime(): RealtimeConfig | null {
  const key = process.env.NEXT_PUBLIC_REVERB_APP_KEY;
  if (!key) return null;

  const port = Number.parseInt(process.env.NEXT_PUBLIC_REVERB_PORT ?? "8080", 10);

  return {
    key,
    host: process.env.NEXT_PUBLIC_REVERB_HOST ?? "localhost",
    port: Number.isFinite(port) ? port : 8080,
    scheme: process.env.NEXT_PUBLIC_REVERB_SCHEME === "https" ? "https" : "http",
  };
}

export const REALTIME = resolveRealtime();

/** Origine WebSocket autorisée par la CSP (ws:// ou wss://), ou null sans temps réel. */
export function realtimeOrigin(config: RealtimeConfig | null = REALTIME): string | null {
  return config ? `${config.scheme === "https" ? "wss" : "ws"}://${config.host}:${config.port}` : null;
}
