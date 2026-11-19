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
