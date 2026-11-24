"use client";

import { useQuery } from "@tanstack/react-query";
import { toast } from "sonner";
import {
  AlarmClockIcon,
  ArrowRightLeftIcon,
  CircleDotIcon,
  DownloadIcon,
  FileIcon,
  LockIcon,
  MessageSquareIcon,
  PaperclipIcon,
  PencilIcon,
  type LucideIcon,
} from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Skeleton } from "@/components/ui/skeleton";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { downloadFile } from "@/lib/api/download";
import { isApiError } from "@/lib/api/errors";
import { formatDateTime, formatDuration, formatRelative } from "@/lib/format/date";
import { cn } from "@/lib/utils";

import { ticketTimelineQuery } from "../api";
import { attachmentDownloadUrl, formatFileSize } from "../attachments";
import { type TimelineEvent, describeEvent } from "../model";

import { TicketStatusBadge } from "./ticket-badges";

const ICONS: Record<TimelineEvent["type"], LucideIcon> = {
  status: CircleDotIcon,
  assignment: ArrowRightLeftIcon,
  comment: MessageSquareIcon,
  attachment: PaperclipIcon,
  update: PencilIcon,
  sla: AlarmClockIcon,
};

const FIELD_LABELS: Record<string, string> = { priority: "Priorité", category: "Catégorie", subject: "Objet" };

function EventBody({ event, ticketId }: { event: TimelineEvent; ticketId: string }) {
  switch (event.type) {
    case "status":
      return (
        <div className="grid gap-2">
          {event.data.from && (
            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
              <TicketStatusBadge status={event.data.from.value} />
              <span aria-hidden>→</span>
              <TicketStatusBadge status={event.data.to.value} />
              {event.data.duration_seconds !== null && (
                <span>
                  après {formatDuration(event.data.duration_seconds)} en « {event.data.from.label} »
                </span>
              )}
            </div>
          )}
          {event.data.reason && (
            <p className="rounded-md border-l-2 border-primary/40 bg-muted/50 px-3 py-2 text-sm whitespace-pre-line">
              {event.data.reason}
            </p>
          )}
        </div>
      );
    case "assignment":
      return event.data.reason ? (
        <p className="text-sm whitespace-pre-line text-muted-foreground">Motif : {event.data.reason}</p>
      ) : null;
    case "update":
      return (
        <ul className="grid gap-1 text-sm">
          {Object.entries(event.data.changes).map(([field, change]) => (
            <li key={field} className="text-muted-foreground">
              {FIELD_LABELS[field] ?? field} : <span className="line-through">{change?.from ?? "—"}</span> →{" "}
              <span className="font-medium text-foreground">{change?.to ?? "—"}</span>
            </li>
          ))}
        </ul>
      );
    case "sla":
      return null;
    case "attachment":
      return (
        // Bouton + fetch avec cookies (et non un lien) : voir downloadFile.
        <button
          type="button"
          onClick={() =>
            downloadFile(attachmentDownloadUrl(ticketId, event.data.id), event.data.name).catch((cause: unknown) =>
              toast.error(isApiError(cause) ? (cause.detail ?? cause.message) : "Téléchargement impossible."),
            )
          }
          className="group/file inline-flex w-fit max-w-full items-center gap-2.5 rounded-md border bg-card px-3 py-2 text-sm transition-colors outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
        >
          <FileIcon className="size-4 shrink-0 text-muted-foreground" aria-hidden />
          <span className="truncate font-medium">{event.data.name}</span>
          <span className="text-xs text-muted-foreground tabular-nums">{formatFileSize(event.data.size)}</span>
          <DownloadIcon
            className="size-4 shrink-0 text-muted-foreground group-hover/file:text-foreground"
            aria-hidden
          />
          <span className="sr-only">Télécharger</span>
        </button>
      );
    case "comment":
      return (
        <p
          className={cn(
            "rounded-md border px-3 py-2 text-sm whitespace-pre-line",
            event.data.is_internal ? "border-warning/40 bg-warning/8" : "bg-card",
          )}
        >
          {/* Texte brut rendu par React (échappé) : aucun HTML d'un commentaire n'est interprété. */}
          {event.data.body}
        </p>
      );
  }
}

/**
 * Chronologie du ticket (historique des opérations) : tout ce qui s'est passé, dans l'ordre,
 * avec l'auteur, les motifs et le temps passé dans chaque état. Lecture seule, comme en base.
 */
export function TicketTimeline({ ticketId }: { ticketId: string }) {
  const timeline = useQuery(ticketTimelineQuery(ticketId));

  if (timeline.isPending) {
    return (
      <div className="grid gap-4">
        {Array.from({ length: 3 }, (_, index) => (
          <Skeleton key={index} className="h-14 w-full" />
        ))}
      </div>
    );
  }

  if (timeline.isError) {
    return <p className="text-sm text-destructive">{timeline.error.message}</p>;
  }

  const events = [...timeline.data].reverse();

  return (
    <ol className="relative grid gap-5 before:absolute before:top-2 before:bottom-2 before:left-[11px] before:w-px before:bg-border">
      {events.map((event, index) => {
        const Icon = ICONS[event.type];
        const internal = event.type === "comment" && event.data.is_internal;

        return (
          <li key={`${event.type}-${event.at}-${index}`} className="relative grid grid-cols-[24px_1fr] gap-3">
            <span
              className={cn(
                "z-10 flex size-6 items-center justify-center rounded-full border bg-background",
                internal && "border-warning/50 text-warning",
              )}
            >
              {internal ? (
                <LockIcon className="size-3" aria-hidden />
              ) : (
                <Icon className="size-3 text-muted-foreground" aria-hidden />
              )}
            </span>
            <div className="grid gap-2 pt-0.5">
              <div className="flex flex-wrap items-baseline gap-x-1.5 text-sm">
                {event.type === "sla" ? (
                  <span
                    className={cn(
                      "font-medium",
                      event.data.kind === "breach" ? "text-destructive" : "text-warning-foreground dark:text-warning",
                    )}
                  >
                    Alerte
                  </span>
                ) : (
                  <span className="font-medium">{event.actor?.name ?? "Système"}</span>
                )}
                <span className="text-muted-foreground">{describeEvent(event)}</span>
                {internal && (
                  <Badge variant="secondary" className="bg-warning/15 text-warning-foreground dark:text-warning">
                    Interne
                  </Badge>
                )}
                <Tooltip>
                  <TooltipTrigger asChild>
                    <time dateTime={event.at} className="ml-auto text-xs text-muted-foreground tabular-nums">
                      {formatRelative(event.at)}
                    </time>
                  </TooltipTrigger>
                  <TooltipContent>{formatDateTime(event.at)}</TooltipContent>
                </Tooltip>
              </div>
              <EventBody event={event} ticketId={ticketId} />
            </div>
          </li>
        );
      })}
    </ol>
  );
}
