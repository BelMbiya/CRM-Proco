/**
 * Mode même origine (NEXT_PUBLIC_API_URL=same-origin) : le navigateur appelle /v1, /sanctum et le
 * WebSocket sur l'adresse de la page ; seul le proxy (Nginx, port 80) les route vers l'API. Une page
 * ouverte directement sur le serveur Next (ex. localhost:3000) n'aurait donc aucune API : chargement
 * infini. On renvoie alors vers la même page sur le proxy.
 *
 * Accès direct = l'adresse demandée porte le port du serveur Next (via le proxy, l'en-tête Host porte
 * celui du proxy, ou aucun). Retourne l'URL de redirection, ou null.
 */
export function sameOriginProxyRedirect(url: URL, sameOrigin: boolean, nextPort: string): string | null {
  if (!sameOrigin || url.port !== nextPort) return null;

  const target = new URL(url.toString());
  target.port = "";

  return target.toString();
}
