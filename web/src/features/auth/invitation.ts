/**
 * Lien d'invitation : `/invitation#token=…&email=…`.
 *
 * Le jeton est dans le FRAGMENT : le navigateur ne l'envoie jamais au serveur (ni journaux
 * d'accès, ni en-tête Referer). Il est lu une fois puis effacé de la barre d'adresse.
 */
export type InvitationLink = { token: string; email: string };

const TOKEN = /^[A-Za-z0-9_-]{20,128}$/;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export function parseInvitationFragment(hash: string): InvitationLink | null {
  const params = new URLSearchParams(hash.startsWith("#") ? hash.slice(1) : hash);
  const token = params.get("token") ?? "";
  const email = (params.get("email") ?? "").trim().toLowerCase();

  return TOKEN.test(token) && EMAIL.test(email) && email.length <= 254 ? { token, email } : null;
}
