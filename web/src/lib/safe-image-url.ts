/**
 * URL d'image reçue de l'API (logo de l'instance) rendue dans un <img> : seules sont admises
 * une URL absolue http(s) et une URL relative à la racine de la page (déploiement à une seule
 * adresse). Tout le reste est refusé : javascript:, data:, et les formes « //hôte » ou « /\hôte »
 * que le navigateur résout vers un AUTRE hôte.
 */
export function safeImageUrl(value: unknown): string | null {
  if (typeof value !== "string") return null;
  if (/^https?:\/\//i.test(value)) return value;
  if (value.startsWith("/") && !/^\/[/\\]/.test(value)) return value;
  return null;
}
