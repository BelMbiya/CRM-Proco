/**
 * Mémoire des modifications faites par d'AUTRES utilisateurs sur des tickets (Observer minimal,
 * lu avec useSyncExternalStore) : la fiche ouverte affiche « Modifié par X » au lieu de laisser
 * l'agent découvrir un conflit (412) au moment d'agir.
 */
export type RemoteChange = { actor: string; action: string; at: number };

type Listener = () => void;

const changes = new Map<string, RemoteChange>();
const listeners = new Set<Listener>();

export const remoteChanges = {
  record(ticketId: string, change: RemoteChange): void {
    changes.set(ticketId, change);
    listeners.forEach((listener) => listener());
  },

  dismiss(ticketId: string): void {
    if (changes.delete(ticketId)) listeners.forEach((listener) => listener());
  },

  get(ticketId: string): RemoteChange | null {
    return changes.get(ticketId) ?? null;
  },

  subscribe(listener: Listener): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
  },
};

const ACTION_LABELS: Record<string, string> = {
  created: "a créé ce ticket",
  updated: "a reclassé ce ticket",
  assigned: "a changé l'assignation",
  transitioned: "a changé le statut",
  commented: "a ajouté un commentaire",
  attachment: "a joint un fichier",
};

export function describeRemoteChange(change: RemoteChange): string {
  return `${change.actor} ${ACTION_LABELS[change.action] ?? "a modifié ce ticket"}`;
}
