"use client";

import { useCallback, useEffect, useMemo, useRef } from "react";

/**
 * Brouillons locaux (US-2.7) : une saisie longue (réponse, description de plainte) survit à une
 * fermeture d'onglet ou une coupure. Stockés dans `localStorage` sous `crm:draft:*`.
 *
 * 🛡️ Sécurité :
 * - seuls des champs de texte libre explicitement choisis sont enregistrés (jamais un formulaire
 *   d'authentification) ;
 * - tout est effacé à la déconnexion (`clearAllDrafts`) et expire au bout de 7 jours ;
 * - toute lecture est validée (valeur falsifiée ignorée) ; un stockage indisponible ne casse
 *   jamais la saisie.
 */

const PREFIX = "crm:draft:";
export const DRAFT_TTL_MS = 7 * 24 * 60 * 60 * 1000;
export const DRAFT_MAX_LENGTH = 20_000;
const WRITE_DELAY_MS = 400;

type Stored = { v: string; at: number };

function isStored(value: unknown): value is Stored {
  return (
    typeof value === "object" &&
    value !== null &&
    typeof (value as Stored).v === "string" &&
    typeof (value as Stored).at === "number"
  );
}

export function readDraft(key: string, now = Date.now()): string | null {
  try {
    const raw = window.localStorage.getItem(PREFIX + key);
    if (raw === null) return null;

    const parsed: unknown = JSON.parse(raw);
    if (!isStored(parsed) || now - parsed.at > DRAFT_TTL_MS) {
      window.localStorage.removeItem(PREFIX + key);
      return null;
    }

    return parsed.v.slice(0, DRAFT_MAX_LENGTH);
  } catch {
    return null;
  }
}

export function writeDraft(key: string, value: string, now = Date.now()): void {
  try {
    if (value.trim() === "") {
      window.localStorage.removeItem(PREFIX + key);
      return;
    }
    const stored: Stored = { v: value.slice(0, DRAFT_MAX_LENGTH), at: now };
    window.localStorage.setItem(PREFIX + key, JSON.stringify(stored));
  } catch {
    // Stockage plein ou interdit : le brouillon est perdu, la saisie continue.
  }
}

export function clearDraft(key: string): void {
  try {
    window.localStorage.removeItem(PREFIX + key);
  } catch {
    // Rien à faire.
  }
}

export function clearAllDrafts(): void {
  try {
    const keys: string[] = [];
    for (let index = 0; index < window.localStorage.length; index++) {
      const key = window.localStorage.key(index);
      if (key?.startsWith(PREFIX)) keys.push(key);
    }
    keys.forEach((key) => window.localStorage.removeItem(key));
  } catch {
    // Rien à faire.
  }
}

/**
 * Écriture différée d'un brouillon : au plus une écriture toutes les 400 ms pendant la frappe,
 * et la dernière valeur est écrite immédiatement si l'onglet se ferme ou si le composant
 * disparaît. `discard()` annule l'écriture en attente et supprime le brouillon (après envoi).
 */
export function useDraftWriter(key: string): { save: (value: string) => void; discard: () => void } {
  const pending = useRef<string | null>(null);
  const timer = useRef<number | undefined>(undefined);

  const flush = useCallback(() => {
    window.clearTimeout(timer.current);
    if (pending.current !== null) writeDraft(key, pending.current);
    pending.current = null;
  }, [key]);

  useEffect(() => {
    window.addEventListener("pagehide", flush);
    return () => {
      window.removeEventListener("pagehide", flush);
      flush();
    };
  }, [flush]);

  const save = useCallback(
    (value: string) => {
      pending.current = value;
      window.clearTimeout(timer.current);
      timer.current = window.setTimeout(flush, WRITE_DELAY_MS);
    },
    [flush],
  );

  const discard = useCallback(() => {
    window.clearTimeout(timer.current);
    pending.current = null;
    clearDraft(key);
  }, [key]);

  return useMemo(() => ({ save, discard }), [save, discard]);
}
