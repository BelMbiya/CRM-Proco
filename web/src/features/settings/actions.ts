"use server";

import { updateTag } from "next/cache";

import { BRANDING_TAG } from "@/lib/branding";

/**
 * Invalide immédiatement la marque mise en cache par le serveur Next (nom, couleur, logo)
 * après une modification des paramètres : l'administrateur voit son changement au rendu suivant.
 *
 * Action publique par nature (Server Action) mais sans effet de bord sensible : elle ne fait
 * que forcer une relecture de /v1/branding, donnée publique.
 */
export async function refreshBranding(): Promise<void> {
  updateTag(BRANDING_TAG);
}
