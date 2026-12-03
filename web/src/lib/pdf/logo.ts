import { API_URL } from "@/lib/env";

/** Logo prêt pour pdfmake : image JPEG en data URL, ou SVG en texte (dessiné en vectoriel). */
export type PdfLogo = { kind: "image"; data: string } | { kind: "svg"; data: string };

const RASTER = new Set(["image/png", "image/webp", "image/jpeg"]);

let cached: Promise<PdfLogo | null> | null = null;

/**
 * Image matricielle → JPEG sur fond blanc (le PDF est blanc). pdfmake ne lit pas le WebP, et ses
 * PNG passent par un sous-worker que tous les navigateurs n'autorisent pas : le JPEG évite les deux.
 */
async function toJpegDataUrl(blob: Blob): Promise<string | null> {
  if (typeof createImageBitmap !== "function" || typeof document === "undefined") return null;

  const bitmap = await createImageBitmap(blob);
  const canvas = document.createElement("canvas");
  canvas.width = bitmap.width;
  canvas.height = bitmap.height;
  const context = canvas.getContext("2d");
  if (!context) return null;

  context.fillStyle = "#ffffff";
  context.fillRect(0, 0, canvas.width, canvas.height);
  context.drawImage(bitmap, 0, 0);
  bitmap.close();

  return canvas.toDataURL("image/jpeg", 0.92);
}

async function fetchLogo(): Promise<PdfLogo | null> {
  try {
    const response = await fetch(`${API_URL}/v1/branding/logo`, { headers: { Accept: "image/*" } });
    if (!response.ok) return null;

    const type = (response.headers.get("Content-Type") ?? "").split(";")[0]?.trim().toLowerCase() ?? "";
    if (type === "image/svg+xml") return { kind: "svg", data: await response.text() };
    if (!RASTER.has(type)) return null;

    const data = await toJpegDataUrl(await response.blob());
    return data ? { kind: "image", data } : null;
  } catch {
    return null;
  }
}

/**
 * Logo de l'entreprise (thème clair : le PDF est sur fond blanc), chargé une fois par page.
 * Absent ou injoignable : le PDF se génère quand même, sans logo.
 */
export function loadPdfLogo(): Promise<PdfLogo | null> {
  cached ??= fetchLogo().then((logo) => {
    if (logo === null) cached = null; // nouvel essai au prochain PDF (logo ajouté entre-temps)
    return logo;
  });
  return cached;
}

/** Tests : oublier le logo mémorisé. */
export function resetPdfLogoCache(): void {
  cached = null;
}
