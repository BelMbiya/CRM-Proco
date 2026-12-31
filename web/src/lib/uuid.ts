/**
 * UUID v4 aléatoire, disponible partout.
 *
 * `crypto.randomUUID()` n'existe que dans un contexte sécurisé (HTTPS ou localhost) : une page
 * ouverte en http://<IP du serveur> échouerait avant même d'envoyer sa requête.
 * `crypto.getRandomValues()` offre le même générateur cryptographique, sans cette restriction.
 */
export function randomUuid(): string {
  if (typeof crypto.randomUUID === "function") return crypto.randomUUID();

  const bytes = crypto.getRandomValues(new Uint8Array(16));
  // RFC 9562 : version 4 (4 bits de l'octet 6) et variante « 10 » (2 bits de l'octet 8).
  bytes[6] = ((bytes[6] ?? 0) & 0x0f) | 0x40;
  bytes[8] = ((bytes[8] ?? 0) & 0x3f) | 0x80;
  const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("");

  return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join("-");
}
