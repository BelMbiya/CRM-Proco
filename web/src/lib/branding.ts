import "server-only";

import { DEFAULT_LANGUAGES, type Language, sanitizeLanguages } from "@/features/customers/languages";
import { API_INTERNAL_URL } from "@/lib/env";

export type Branding = {
  companyName: string;
  primaryColor: string;
  /** Couleur du halo des boutons ; null : la couleur principale. */
  accentColor: string | null;
  logoUrl: string | null;
  /** Logo du thème sombre (texte clair) ; null : le logo principal. */
  logoDarkUrl: string | null;
  /** Langues proposées aux clients (paramètre de l'entreprise). */
  customerLanguages: Language[];
};

const DEFAULT_BRANDING: Branding = {
  companyName: "CRM",
  primaryColor: "#1D4ED8",
  accentColor: null,
  logoUrl: null,
  logoDarkUrl: null,
  customerLanguages: [...DEFAULT_LANGUAGES],
};

const HEX_COLOR = /^#[0-9A-Fa-f]{6}$/;

/** Étiquette de cache de la marque : invalidée après une modification des paramètres. */
export const BRANDING_TAG = "branding";

/**
 * Marque de l'instance (nom, couleur, logo), lue côté serveur au rendu et mise en cache 60 s.
 * Défense en profondeur : la couleur est revalidée avant d'être injectée dans le style de la page,
 * et l'interface reste utilisable (marque par défaut) si l'API est momentanément injoignable.
 */
export async function getBranding(): Promise<Branding> {
  try {
    const response = await fetch(`${API_INTERNAL_URL}/v1/branding`, {
      headers: { Accept: "application/json" },
      next: { revalidate: 60, tags: [BRANDING_TAG] },
      signal: AbortSignal.timeout(2_000),
    });

    if (!response.ok) return DEFAULT_BRANDING;

    const { data } = (await response.json()) as {
      data?: {
        company_name?: unknown;
        primary_color?: unknown;
        accent_color?: unknown;
        logo_url?: unknown;
        logo_dark_url?: unknown;
        customer_languages?: unknown;
      };
    };

    return {
      companyName:
        typeof data?.company_name === "string" && data.company_name.trim() !== ""
          ? data.company_name
          : DEFAULT_BRANDING.companyName,
      primaryColor:
        typeof data?.primary_color === "string" && HEX_COLOR.test(data.primary_color)
          ? data.primary_color
          : DEFAULT_BRANDING.primaryColor,
      accentColor:
        typeof data?.accent_color === "string" && HEX_COLOR.test(data.accent_color) ? data.accent_color : null,
      logoUrl: typeof data?.logo_url === "string" && data.logo_url.startsWith("http") ? data.logo_url : null,
      logoDarkUrl:
        typeof data?.logo_dark_url === "string" && data.logo_dark_url.startsWith("http") ? data.logo_dark_url : null,
      customerLanguages: sanitizeLanguages(data?.customer_languages),
    };
  } catch {
    return DEFAULT_BRANDING;
  }
}
