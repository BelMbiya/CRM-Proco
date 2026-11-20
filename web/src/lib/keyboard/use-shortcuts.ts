"use client";

import { useEffect, useRef } from "react";

import { shortcutKey } from "./shortcuts";

/**
 * Abonne le composant à des raccourcis « une touche » tant qu'il est monté.
 * Un seul écouteur par appel ; la table la plus récente est toujours utilisée (pas de réabonnement
 * à chaque rendu). Une touche traitée est consommée (`preventDefault`) : elle ne s'écrit pas
 * dans le champ qui reçoit le focus et n'atteint pas les autres abonnés.
 */
export function useShortcuts(handlers: Record<string, () => void>, enabled = true): void {
  const latest = useRef(handlers);

  useEffect(() => {
    latest.current = handlers;
  });

  useEffect(() => {
    if (!enabled) return;

    const onKeyDown = (event: KeyboardEvent) => {
      const key = shortcutKey(event);
      const handler = key === null ? undefined : latest.current[key];
      if (!handler) return;

      event.preventDefault();
      handler();
    };

    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [enabled]);
}
