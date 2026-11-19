/**
 * Destination après connexion, prise dans `?redirect=` : uniquement un chemin interne.
 * Empêche la redirection ouverte (OWASP A01) : `//evil.com`, `https://evil.com`,
 * `/\evil.com` ou `javascript:` reviennent à la page d'accueil.
 */
export function safeRedirect(target: string | null | undefined, fallback = "/"): string {
  if (!target || !target.startsWith("/") || target.startsWith("//") || target.startsWith("/\\")) {
    return fallback;
  }

  try {
    const url = new URL(target, "http://crm.invalid");

    if (url.origin !== "http://crm.invalid") {
      return fallback;
    }

    return `${url.pathname}${url.search}${url.hash}`;
  } catch {
    return fallback;
  }
}
