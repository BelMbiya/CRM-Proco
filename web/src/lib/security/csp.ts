/**
 * Content-Security-Policy du front (US-0.11), construite par requête dans src/proxy.ts.
 *
 * - scripts : uniquement ceux portant le nonce de la requête ('strict-dynamic' propage la confiance
 *   aux scripts qu'ils chargent) → un script injecté (XSS) ne s'exécute pas ;
 * - <style> : nonce, plus le seul bloc de Sonner autorisé par empreinte exacte ;
 * - attributs style="" : autorisés (positionnement des menus Radix), sans risque d'exécution ;
 * - réseau : uniquement le front, l'API et son WebSocket (temps réel) ; images : front, API (logo) et data: (QR code 2FA) ;
 * - aucune mise en cadre (anti-clickjacking), aucun plugin, aucune redirection de formulaire.
 */

/** Empreinte du CSS injecté par Sonner (vérifiée par sonner-style-hash.test.ts). */
export const SONNER_STYLE_HASH = "sha256-StEaX+se6YS7pqjzrzMIA0KaX9zF/8zAhvQXZAe5epY=";

/**
 * Empreinte d'une feuille vide : Sonner insère son <style> vide avant de le remplir. Sans effet
 * (aucune règle), elle évite une fausse alerte qui masquerait les vraies violations.
 */
export const EMPTY_STYLE_HASH = "sha256-47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=";

export function buildContentSecurityPolicy(options: {
  nonce: string;
  /** Origine de l'API si distincte du front ; null quand elle est servie sur la même adresse ('self'). */
  apiOrigin: string | null;
  isDev: boolean;
  /** WebSocket du temps réel (ws:// ou wss://), si configuré. */
  realtimeOrigin?: string | null;
}): string {
  const { nonce, apiOrigin, isDev, realtimeOrigin } = options;
  const api = apiOrigin ? [apiOrigin] : [];

  const directives: Record<string, string[]> = {
    "default-src": ["'self'"],
    "script-src": ["'self'", `'nonce-${nonce}'`, "'strict-dynamic'", ...(isDev ? ["'unsafe-eval'"] : [])],
    // En développement, Turbopack injecte le CSS par des <style> sans nonce (rechargement à chaud) :
    // 'unsafe-inline' n'est alors accepté qu'en dev (il est ignoré dès qu'un nonce est présent).
    "style-src-elem": isDev
      ? ["'self'", "'unsafe-inline'"]
      : ["'self'", `'nonce-${nonce}'`, `'${SONNER_STYLE_HASH}'`, `'${EMPTY_STYLE_HASH}'`],
    "style-src-attr": ["'unsafe-inline'"],
    "img-src": ["'self'", "data:", "blob:", ...api],
    "font-src": ["'self'"],
    "connect-src": ["'self'", ...api, ...(realtimeOrigin ? [realtimeOrigin] : [])],
    "object-src": ["'none'"],
    "base-uri": ["'self'"],
    "form-action": ["'self'"],
    "frame-ancestors": ["'none'"],
    "manifest-src": ["'self'"],
    "worker-src": ["'self'", "blob:"],
  };

  const policy = Object.entries(directives).map(([name, values]) => `${name} ${values.join(" ")}`);

  if (!isDev) {
    policy.push("upgrade-insecure-requests");
  }

  return policy.join("; ");
}
