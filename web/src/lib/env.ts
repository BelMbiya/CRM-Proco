/**
 * Configuration publique du front. `NEXT_PUBLIC_*` est inliné au build : la valeur doit
 * être lue littéralement (process.env.NEXT_PUBLIC_API_URL) pour être remplacée.
 *
 * Valeur spéciale « same-origin » (NEXT_PUBLIC_API_URL et NEXT_PUBLIC_REVERB_HOST) : le front et
 * l'API sont servis sur la MÊME adresse par le proxy (Nginx route /v1, /sanctum, /app vers l'API).
 * Aucun nom de domaine ni aucune IP n'est figé au build : http://localhost sur le poste,
 * http://<IP du poste> depuis le réseau. CORS inutile, la CSP se limite à 'self'.
 */
export const SAME_ORIGIN = "same-origin";

const LOCAL_API = "http://localhost:8000";

function resolveApiUrl(): string {
  const value = process.env.NEXT_PUBLIC_API_URL;

  if (value === SAME_ORIGIN) {
    return "";
  }

  if (value) {
    return value.replace(/\/+$/, "");
  }

  if (process.env.NODE_ENV === "production") {
    throw new Error("NEXT_PUBLIC_API_URL est obligatoire en production.");
  }

  return LOCAL_API;
}

/** Origine publique de l'API Laravel (sans /v1), vue par le navigateur ; "" = même origine que la page. */
export const API_URL = resolveApiUrl();

/** Origine de l'API à autoriser en plus de 'self' dans la CSP ; null en même origine. */
export const API_ORIGIN: string | null = API_URL ? new URL(API_URL).origin : null;

/**
 * Origine de l'API vue par le serveur Next (réseau interne en production).
 * Utilisée uniquement côté serveur (ex. marque de l'instance au rendu) : toujours absolue.
 */
export const API_INTERNAL_URL = (process.env.API_INTERNAL_URL ?? (API_URL || LOCAL_API)).replace(/\/+$/, "");

/** Hôte, port et schéma null = ceux de la page (mode même origine). */
export type RealtimeConfig = {
  key: string;
  host: string | null;
  port: number | null;
  scheme: "http" | "https" | null;
};

/**
 * Temps réel (Reverb). Facultatif : sans clé, l'application reste fonctionnelle et se rafraîchit
 * périodiquement. La clé est PUBLIQUE (identifie l'application) ; le secret reste côté API.
 */
function resolveRealtime(): RealtimeConfig | null {
  const key = process.env.NEXT_PUBLIC_REVERB_APP_KEY;
  if (!key) return null;

  if (process.env.NEXT_PUBLIC_REVERB_HOST === SAME_ORIGIN) {
    return { key, host: null, port: null, scheme: null };
  }

  const port = Number.parseInt(process.env.NEXT_PUBLIC_REVERB_PORT ?? "8080", 10);

  return {
    key,
    host: process.env.NEXT_PUBLIC_REVERB_HOST ?? "localhost",
    port: Number.isFinite(port) ? port : 8080,
    scheme: process.env.NEXT_PUBLIC_REVERB_SCHEME === "https" ? "https" : "http",
  };
}

export const REALTIME = resolveRealtime();

/** Origine WebSocket à autoriser par la CSP (ws:// ou wss://) ; null sans temps réel ou en même origine ('self'). */
export function realtimeOrigin(config: RealtimeConfig | null = REALTIME): string | null {
  if (!config || config.host === null) return null;
  return `${config.scheme === "https" ? "wss" : "ws"}://${config.host}:${config.port}`;
}

/** Cible effective du WebSocket, complétée par l'adresse de la page en mode même origine. */
export function resolveRealtimeTarget(config: RealtimeConfig, page: URL): { host: string; port: number; tls: boolean } {
  const tls = config.scheme === null ? page.protocol === "https:" : config.scheme === "https";
  const pagePort = page.port ? Number.parseInt(page.port, 10) : tls ? 443 : 80;

  return { host: config.host ?? page.hostname, port: config.port ?? pagePort, tls };
}
