/**
 * Raccourcis clavier « une touche » (US-2.7). Fonction pure : décide si un `keydown` doit être
 * traité comme un raccourci, et sous quelle forme normalisée.
 *
 * Règles :
 * - jamais pendant une saisie (champ, zone de texte, liste, élément éditable) ;
 * - jamais avec Ctrl / ⌘ / Alt (réservés au navigateur et à la palette Ctrl+K) ;
 * - jamais pendant une composition IME ni quand une fenêtre modale est ouverte ;
 * - jamais si un autre gestionnaire a déjà traité l'événement.
 */

const TEXT_INPUT_TYPES = new Set([
  "text",
  "search",
  "email",
  "password",
  "tel",
  "url",
  "number",
  "date",
  "datetime-local",
  "month",
  "time",
  "week",
]);

export function isEditableTarget(target: EventTarget | null): boolean {
  if (!(target instanceof HTMLElement)) return false;
  if (target.isContentEditable || target.closest('[contenteditable]:not([contenteditable="false"])')) return true;
  if (target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement) return true;
  if (target instanceof HTMLInputElement) return TEXT_INPUT_TYPES.has(target.type);

  return false;
}

// Fenêtre modale, tiroir, menu ou liste déroulante ouverts : leurs touches leur appartiennent.
const OVERLAY_SELECTOR = [
  '[role="dialog"][aria-modal="true"]',
  '[role="dialog"][data-state="open"]',
  '[role="alertdialog"]',
  '[role="menu"][data-state="open"]',
  '[role="listbox"][data-state="open"]',
].join(", ");

function modalIsOpen(): boolean {
  return document.querySelector(OVERLAY_SELECTOR) !== null;
}

export function shortcutKey(event: KeyboardEvent): string | null {
  if (!event.key || event.defaultPrevented || event.isComposing) return null;
  if (event.ctrlKey || event.metaKey || event.altKey) return null;
  if (isEditableTarget(event.target)) return null;
  if (modalIsOpen()) return null;

  return event.key.length === 1 ? event.key.toLowerCase() : null;
}

/** Catalogue affiché dans l'aide (`?`). Source unique : l'aide ne peut pas mentir. */
export const SHORTCUTS = [
  { keys: ["N"], label: "Nouveau ticket", scope: "Partout" },
  { keys: ["Ctrl", "K"], label: "Palette de commandes", scope: "Partout" },
  { keys: ["?"], label: "Afficher cette aide", scope: "Partout" },
  { keys: ["/"], label: "Rechercher dans la file", scope: "File des tickets" },
  { keys: ["J"], label: "Ticket suivant", scope: "File des tickets" },
  { keys: ["K"], label: "Ticket précédent", scope: "File des tickets" },
  { keys: ["Entrée"], label: "Ouvrir le ticket sélectionné", scope: "File des tickets" },
  { keys: ["R"], label: "Noter un échange client", scope: "Fiche ticket" },
  { keys: ["Ctrl", "Entrée"], label: "Enregistrer l'échange", scope: "Fiche ticket" },
  { keys: ["1…9"], label: "Répondre à la question en cours", scope: "Poste d'appel" },
  { keys: ["Ctrl", "Entrée"], label: "Terminer l'appel", scope: "Poste d'appel" },
  { keys: ["Ctrl", "S"], label: "Enregistrer tout de suite", scope: "Concepteur de questionnaire" },
] as const;
