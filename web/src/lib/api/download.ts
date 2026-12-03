import { ApiError } from "./errors";

/**
 * Téléchargement d'un fichier protégé de l'API (export Excel, pièce jointe).
 *
 * Pourquoi pas un simple lien : le front envoie `Referrer-Policy: no-referrer`. Une navigation
 * vers l'API n'a alors ni Referer ni Origin, et Sanctum ne reconnaît pas la session (401).
 * Un `fetch` avec cookies porte l'en-tête Origin : la session et les contrôles d'accès s'appliquent
 * normalement, sans affaiblir la politique de confidentialité. Le fichier est ensuite remis au
 * navigateur via une URL `blob:` locale, libérée aussitôt.
 */
export async function downloadFile(url: string, fallbackName: string): Promise<void> {
  let response: Response;
  try {
    response = await fetch(url, {
      credentials: "include",
      headers: { Accept: "application/octet-stream, application/problem+json" },
    });
  } catch {
    throw ApiError.network();
  }

  if (!response.ok) {
    const body: unknown = await response.json().catch(() => null);
    throw ApiError.fromProblem(response, body);
  }

  const blob = await response.blob();
  saveBlob(blob, filenameFromDisposition(response.headers.get("Content-Disposition")) ?? fallbackName);
}

/** Remet un fichier produit localement (PDF généré, export téléchargé) au navigateur. */
export function saveBlob(blob: Blob, name: string): void {
  const objectUrl = URL.createObjectURL(blob);

  try {
    const link = Object.assign(document.createElement("a"), { href: objectUrl, download: name, rel: "noopener" });
    document.body.append(link);
    link.click();
    link.remove();
  } finally {
    // Laisser au navigateur le temps de démarrer l'enregistrement avant de libérer la mémoire.
    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 10_000);
  }
}

/**
 * Nom de fichier de `Content-Disposition` (RFC 6266 : `filename*` UTF-8 prioritaire).
 * 🛡️ Ne garde que le nom de base, sans chemin ni caractère de contrôle.
 */
export function filenameFromDisposition(header: string | null): string | null {
  if (!header) return null;

  const encoded = /filename\*\s*=\s*(?:UTF-8|utf-8)''([^;]+)/.exec(header)?.[1];
  const plain = /filename\s*=\s*"([^"]*)"/.exec(header)?.[1] ?? /filename\s*=\s*([^;]+)/.exec(header)?.[1];

  let name: string | undefined;
  try {
    name = encoded ? decodeURIComponent(encoded.trim()) : plain?.trim();
  } catch {
    name = plain?.trim();
  }
  if (!name) return null;

  const safe = (name.split(/[/\\]/).pop() ?? "").replace(/[\u0000-\u001f\u007f]/g, "").trim();
  return safe === "" ? null : safe;
}
