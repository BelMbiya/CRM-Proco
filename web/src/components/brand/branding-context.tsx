"use client";

import { createContext, useContext } from "react";

import { DEFAULT_LANGUAGES, type Language } from "@/features/customers/languages";
import type { Branding } from "@/lib/branding";

/**
 * Marque de l'entreprise (nom, couleur…) accessible partout dans l'application connectée
 * (en-têtes des PDF, libellés), sans la faire descendre de composant en composant.
 * (`lib/branding` est réservé au serveur : seul son type est importé ici.)
 */
const BrandingContext = createContext<Branding>({
  companyName: "CRM",
  primaryColor: "#1D4ED8",
  accentColor: null,
  logoUrl: null,
  logoDarkUrl: null,
  faviconUrl: null,
  customerLanguages: [...DEFAULT_LANGUAGES],
});

export function BrandingProvider({ branding, children }: { branding: Branding; children: React.ReactNode }) {
  return <BrandingContext.Provider value={branding}>{children}</BrandingContext.Provider>;
}

export function useBranding(): Branding {
  return useContext(BrandingContext);
}

/** Langues proposées aux clients (fiche, concepteur de questionnaire, poste d'appel). */
export function useCustomerLanguages(): Language[] {
  return useContext(BrandingContext).customerLanguages;
}
