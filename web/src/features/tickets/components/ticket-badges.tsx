import { Badge } from "@/components/ui/badge";
import { cn } from "@/lib/utils";

import {
  PRIORITY_LABELS,
  PRIORITY_RANK,
  STATUS_LABELS,
  type TicketPriority,
  type TicketStatus,
  isTicketPriority,
  isTicketStatus,
} from "../model";

/**
 * Codes couleur des statuts : bleu = à prendre, marque = attribué, ambre = en traitement,
 * gris = en attente ou terminé, vert = résolu, rouge = annulé. Toujours doublés d'un libellé
 * (jamais la couleur seule : accessibilité daltonisme).
 */
const STATUS_STYLES: Record<TicketStatus, string> = {
  new: "bg-info/12 text-info",
  assigned: "bg-primary/10 text-primary",
  in_progress: "bg-warning/15 text-warning-foreground dark:text-warning",
  waiting_customer: "bg-muted text-muted-foreground",
  waiting_third_party: "bg-muted text-muted-foreground",
  resolved: "bg-success/12 text-success",
  closed: "bg-muted text-muted-foreground",
  cancelled: "bg-destructive/10 text-destructive",
};

export function TicketStatusBadge({ status, className }: { status: string; className?: string }) {
  const known = isTicketStatus(status) ? status : null;
  const waiting = known === "waiting_customer" || known === "waiting_third_party";

  return (
    <Badge variant="secondary" className={cn("gap-1.5 font-medium", known && STATUS_STYLES[known], className)}>
      <span aria-hidden className={cn("size-1.5 rounded-full", waiting ? "border border-current" : "bg-current")} />
      {known ? STATUS_LABELS[known] : status}
    </Badge>
  );
}

const PRIORITY_COLOR: Record<TicketPriority, string> = {
  low: "text-muted-foreground/70",
  normal: "text-muted-foreground",
  high: "text-warning",
  critical: "text-destructive",
};

const BAR_HEIGHTS = ["h-1.5", "h-2", "h-2.5", "h-3"] as const;

/**
 * Indicateur de priorité « barres de signal » : lisible d'un coup d'œil dans une file dense,
 * le libellé reste disponible pour les lecteurs d'écran et en option visible.
 */
export function TicketPriority({ priority, withLabel = false }: { priority: string; withLabel?: boolean }) {
  if (!isTicketPriority(priority)) return <span>{priority}</span>;

  const rank = PRIORITY_RANK[priority];

  return (
    <span className={cn("inline-flex items-center gap-1.5", PRIORITY_COLOR[priority])}>
      <span aria-hidden className="inline-flex items-end gap-[2px]">
        {BAR_HEIGHTS.map((height, index) => (
          <span
            key={height}
            className={cn("w-[3px] rounded-[1px]", height, index < rank ? "bg-current" : "bg-current opacity-20")}
          />
        ))}
      </span>
      <span className={cn(withLabel ? "text-sm font-medium" : "sr-only")}>{PRIORITY_LABELS[priority]}</span>
    </span>
  );
}
