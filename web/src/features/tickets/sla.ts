import { formatRelative } from "@/lib/format/date";

import type { TicketSummary } from "./model";

export type Sla = NonNullable<TicketSummary["sla"]>;
export type SlaClock = Sla["first_response"];
export type SlaTone = "ok" | "warning" | "danger" | "muted" | "success";

const TONE: Record<string, SlaTone> = {
  ok: "ok",
  warning: "warning",
  breached: "danger",
  missed: "danger",
  met: "success",
  paused: "muted",
  stopped: "muted",
};

/** Libellé d'une échéance à un instant donné (« dans 2 h », « dépassé il y a 10 min »…). */
export function describeClock(clock: SlaClock, now: Date = new Date()): { label: string; tone: SlaTone } {
  const relative = formatRelative(clock.due_at, now);
  const tone = TONE[clock.state] ?? "muted";

  switch (clock.state) {
    case "met":
      return { label: "Tenu", tone };
    case "missed":
      return { label: "Tenu en retard", tone };
    case "paused":
      return { label: "Suspendu (attente client)", tone };
    case "stopped":
      return { label: "Sans objet", tone };
    case "breached":
      return { label: `Dépassé ${relative}`, tone };
    case "warning":
      return { label: `Bientôt : ${relative}`, tone };
    default:
      return { label: `Échéance ${relative}`, tone };
  }
}

/**
 * Échéance à mettre en avant dans la file : la première réponse tant qu'elle n'est pas donnée,
 * sinon la résolution. Null quand il n'y a plus rien à surveiller.
 */
export function relevantClock(
  sla: Sla | null | undefined,
): { metric: "first_response" | "resolution"; clock: SlaClock } | null {
  if (!sla) return null;

  const pending = (clock: SlaClock) => !["met", "missed", "stopped"].includes(clock.state);

  if (pending(sla.first_response)) return { metric: "first_response", clock: sla.first_response };
  if (pending(sla.resolution)) return { metric: "resolution", clock: sla.resolution };

  return null;
}
