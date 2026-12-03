import { cn } from "@/lib/utils";

import type { Campaign } from "../api";

const TONES: Record<string, string> = {
  draft: "bg-muted-foreground",
  active: "bg-success",
  paused: "bg-warning",
  completed: "bg-primary",
  archived: "bg-muted-foreground/50",
};

/** Statut d'une campagne : pastille + libellé (la couleur n'est jamais seule porteuse de sens). */
export function CampaignStatusBadge({ status }: { status: Campaign["status"] }) {
  return (
    <span className="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-medium">
      <span className={cn("size-1.5 rounded-full", TONES[status.value] ?? "bg-muted-foreground")} aria-hidden />
      {status.label}
    </span>
  );
}
