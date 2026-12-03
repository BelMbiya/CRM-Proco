import { useSyncExternalStore } from "react";

const MOBILE_BREAKPOINT = 768;
const QUERY = `(max-width: ${MOBILE_BREAKPOINT - 1}px)`;

function subscribe(onChange: () => void): () => void {
  const media = window.matchMedia(QUERY);
  media.addEventListener("change", onChange);

  return () => media.removeEventListener("change", onChange);
}

/**
 * Écran étroit (< 768 px). Abonnement direct à la media query via useSyncExternalStore :
 * pas d'état intermédiaire ni de rendu en cascade ; « false » au rendu serveur.
 */
export function useIsMobile(): boolean {
  return useSyncExternalStore(
    subscribe,
    () => window.matchMedia(QUERY).matches,
    () => false,
  );
}
