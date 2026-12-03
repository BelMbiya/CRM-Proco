import type { components, operations } from "@/lib/api/schema";

export type TicketSummary = components["schemas"]["TicketResource"];
export type TicketDetail = components["schemas"]["TicketDetailResource"];
/** Nœud de l'arbre filtré par équipe (US-3.1) : `selectable`, `teams` (vide = toutes). */
export type TicketCategory =
  operations["ticket-categories.index"]["responses"][200]["content"]["application/json"]["data"][number];
export type Team = components["schemas"]["TeamResource"];
export type UserSummary = components["schemas"]["UserSummaryResource"];
export type AllowedTransition = components["schemas"]["AllowedTransitionResource"];
export type TicketComment = components["schemas"]["TicketCommentResource"];
export type TransitionValue = AllowedTransition["value"];

// --- Énumérations (miroir de App\Domain\Ticket) -------------------------------------------

export const TICKET_STATUSES = [
  "new",
  "assigned",
  "in_progress",
  "waiting_customer",
  "waiting_third_party",
  "resolved",
  "closed",
  "cancelled",
] as const;
export type TicketStatus = (typeof TICKET_STATUSES)[number];

export const OPEN_STATUSES: readonly TicketStatus[] = [
  "new",
  "assigned",
  "in_progress",
  "waiting_customer",
  "waiting_third_party",
];

export const STATUS_LABELS: Record<TicketStatus, string> = {
  new: "Nouveau",
  assigned: "Assigné",
  in_progress: "En cours",
  waiting_customer: "En attente du client",
  waiting_third_party: "En attente d'un tiers",
  resolved: "Résolu",
  closed: "Clos",
  cancelled: "Annulé",
};

export const TICKET_PRIORITIES = ["low", "normal", "high", "critical"] as const;
export type TicketPriority = (typeof TICKET_PRIORITIES)[number];

export const PRIORITY_LABELS: Record<TicketPriority, string> = {
  low: "Basse",
  normal: "Normale",
  high: "Haute",
  critical: "Critique",
};

/** Rang de la priorité (1 à 4) : nombre de barres de l'indicateur visuel. */
export const PRIORITY_RANK: Record<TicketPriority, number> = { low: 1, normal: 2, high: 3, critical: 4 };

export const TICKET_CHANNELS = ["phone", "email", "whatsapp", "walk_in", "other"] as const;
export type TicketChannel = (typeof TICKET_CHANNELS)[number];

export const CHANNEL_LABELS: Record<TicketChannel, string> = {
  phone: "Téléphone",
  email: "E-mail",
  whatsapp: "WhatsApp",
  walk_in: "En agence",
  other: "Autre",
};

export function isTicketStatus(value: string): value is TicketStatus {
  return (TICKET_STATUSES as readonly string[]).includes(value);
}

export function isTicketPriority(value: string): value is TicketPriority {
  return (TICKET_PRIORITIES as readonly string[]).includes(value);
}

export function isOpen(status: string): boolean {
  return (OPEN_STATUSES as readonly string[]).includes(status);
}

// --- Chronologie --------------------------------------------------------------------------
// Types écrits à la main : la chronologie est une union que l'OpenAPI généré décrit imparfaitement
// (champs nullables). Ils reflètent exactement App\Queries\Tickets\TicketTimeline.

type EnumValue = { value: string; label: string };
type TeamRef = { id: string; name: string };

type EventBase = { at: string; actor: UserSummary | null };

export type TimelineEvent =
  | (EventBase & {
      type: "status";
      data: {
        from: EnumValue | null;
        to: EnumValue;
        transition: EnumValue | null;
        reason: string | null;
        duration_seconds: number | null;
      };
    })
  | (EventBase & {
      type: "assignment";
      data: {
        from_assignee: UserSummary | null;
        to_assignee: UserSummary | null;
        from_team: TeamRef | null;
        to_team: TeamRef | null;
        reason: string | null;
      };
    })
  | (EventBase & {
      type: "comment";
      data: { id: string; body: string; is_internal: boolean };
    })
  | (EventBase & {
      type: "attachment";
      data: { id: string; name: string; mime_type: string; size: number; comment_id: string | null };
    })
  | (EventBase & {
      type: "update";
      data: {
        changes: Partial<Record<"priority" | "category" | "subject", { from: string | null; to: string | null }>>;
      };
    })
  | (EventBase & {
      type: "sla";
      data: { kind: "warning" | "breach"; metric: "first_response" | "resolution" };
    });

/** Transitions au passé composé, pour la chronologie (« Awa Diallo a résolu le ticket »). */
const TRANSITION_PAST: Record<TransitionValue, string> = {
  start: "a démarré le traitement",
  wait_for_customer: "a mis le ticket en attente du client",
  wait_for_third_party: "a mis le ticket en attente d'un tiers",
  resume: "a repris le traitement",
  resolve: "a résolu le ticket",
  reopen: "a rouvert le ticket",
  close: "a clos le ticket",
  cancel: "a annulé le ticket",
};

/**
 * Résumé lisible d'un événement de chronologie (« a démarré le traitement », « a assigné à … »).
 */
export function describeEvent(event: TimelineEvent): string {
  switch (event.type) {
    case "status":
      if (event.data.from === null) return "a créé le ticket";
      if (event.data.transition && event.data.transition.value in TRANSITION_PAST) {
        return TRANSITION_PAST[event.data.transition.value as TransitionValue];
      }
      return `statut passé à « ${event.data.to.label} »`;
    case "assignment": {
      const { from_team, to_team, to_assignee } = event.data;
      const teamChanged = from_team?.id !== to_team?.id && to_team !== null;
      const target = to_assignee ? to_assignee.name : "personne";

      return teamChanged
        ? `a orienté le ticket vers ${to_team.name}, assigné à ${target}`
        : `a assigné le ticket à ${target}`;
    }
    case "comment":
      return event.data.is_internal ? "a ajouté une note interne" : "a noté un échange client";
    case "attachment":
      return "a joint un fichier";
    case "update":
      return "a reclassé le ticket";
    case "sla": {
      const what = event.data.metric === "first_response" ? "première réponse" : "résolution";
      return event.data.kind === "breach" ? `Délai de ${what} dépassé` : `Délai de ${what} bientôt atteint`;
    }
  }
}

/** Transitions qui demandent une confirmation explicite (irréversibles ou terminales). */
export const DESTRUCTIVE_TRANSITIONS: readonly TransitionValue[] = ["cancel", "close"];

/** Libellé du champ motif selon la transition (la résolution demande une note, pas un « motif »). */
export function reasonLabel(transition: TransitionValue): string {
  return transition === "resolve" ? "Note de résolution" : "Motif";
}
