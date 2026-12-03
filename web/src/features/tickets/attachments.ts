import { API_URL } from "@/lib/env";

/**
 * Pièces jointes côté front : contrôle de surface AVANT l'envoi (évite d'envoyer 10 Mo pour
 * rien) ; l'API revérifie tout sur le contenu réel (type, macros, scripts).
 */
export const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;
export const MAX_FILES_PER_MESSAGE = 5;
export const ACCEPTED_EXTENSIONS = ["pdf", "jpg", "jpeg", "png", "webp", "docx", "xlsx"] as const;

/** Valeur de l'attribut `accept` du sélecteur de fichiers. */
export const ACCEPT_ATTRIBUTE = ACCEPTED_EXTENSIONS.map((extension) => `.${extension}`).join(",");

export function attachmentProblem(file: Pick<File, "name" | "size">): string | null {
  const extension = file.name.split(".").pop()?.toLowerCase() ?? "";

  if (!(ACCEPTED_EXTENSIONS as readonly string[]).includes(extension)) {
    return `${file.name} : type non accepté (PDF, image, Word .docx ou Excel .xlsx).`;
  }
  if (file.size === 0) return `${file.name} : fichier vide.`;
  if (file.size > MAX_ATTACHMENT_BYTES) return `${file.name} : dépasse 10 Mo.`;

  return null;
}

const units = ["o", "Ko", "Mo", "Go"] as const;
const number = new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 1 });

export function formatFileSize(bytes: number): string {
  let value = bytes;
  let unit = 0;

  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit += 1;
  }

  return `${number.format(value)} ${units[unit]}`;
}

/**
 * Lien de téléchargement : navigation directe vers l'API (cookie de session envoyé, droits
 * vérifiés et téléchargement tracé côté serveur). Les identifiants sont des ULID validés.
 */
export function attachmentDownloadUrl(ticketId: string, attachmentId: string): string {
  return `${API_URL}/v1/tickets/${encodeURIComponent(ticketId)}/attachments/${encodeURIComponent(attachmentId)}`;
}

/** Lien de téléchargement d'un export (privé à son auteur, vérifié et tracé côté serveur). */
export function exportDownloadUrl(exportId: string): string {
  return `${API_URL}/v1/ticket-exports/${encodeURIComponent(exportId)}/download`;
}
