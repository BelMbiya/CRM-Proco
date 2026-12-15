import { AlarmClockIcon, CheckIcon, PauseIcon, SirenIcon, TimerIcon, type LucideIcon } from "lucide-react";

import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { formatDateTime } from "@/lib/format/date";
import { cn } from "@/lib/utils";

import { type SlaClock, type SlaTone, describeClock } from "../sla";

const STYLE: Record<SlaTone, { className: string; icon: LucideIcon }> = {
  ok: { className: "text-muted-foreground", icon: TimerIcon },
  warning: { className: "text-warning-foreground dark:text-warning font-medium", icon: AlarmClockIcon },
  danger: { className: "text-destructive font-medium", icon: SirenIcon },
  success: { className: "text-success", icon: CheckIcon },
  muted: { className: "text-muted-foreground", icon: PauseIcon },
};

/**
 * Indicateur d'échéance SLA : icône + texte (jamais la couleur seule), date exacte au survol.
 */
export function SlaIndicator({
  clock,
  label,
  compact = false,
}: {
  clock: SlaClock;
  label?: string;
  compact?: boolean;
}) {
  const { label: text, tone } = describeClock(clock);
  const { className, icon: Icon } = STYLE[tone];

  return (
    <Tooltip>
      <TooltipTrigger asChild>
        <span
          className={cn(
            "relative z-10 inline-flex gap-1.5",
            // Ligne de tableau : une seule ligne ; panneau de détails (étroit) : le texte passe à la ligne.
            compact ? "items-center text-xs whitespace-nowrap" : "items-start text-sm",
            className,
          )}
        >
          <Icon className={cn("size-3.5 shrink-0", !compact && "mt-0.5")} aria-hidden />
          {label && <span className="text-muted-foreground">{label} :</span>}
          {text}
        </span>
      </TooltipTrigger>
      <TooltipContent>Échéance : {formatDateTime(clock.due_at)} (heures ouvrées)</TooltipContent>
    </Tooltip>
  );
}
