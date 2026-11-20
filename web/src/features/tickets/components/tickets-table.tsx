"use client";

import { TicketIcon, UserRoundIcon } from "lucide-react";
import Link from "next/link";

import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Skeleton } from "@/components/ui/skeleton";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { formatDateTime, formatRelative } from "@/lib/format/date";
import { initials } from "@/lib/format/initials";
import { cn } from "@/lib/utils";

import type { TicketSummary } from "../model";

import { TicketPriority, TicketStatusBadge } from "./ticket-badges";

/**
 * Liste de tickets (file, historique d'un client). Ligne entière cliquable vers la fiche,
 * colonnes réduites selon le contexte (`hideCustomer` sur la fiche client).
 */
export function TicketsTable({
  tickets,
  loading,
  hideCustomer = false,
  empty,
}: {
  tickets: TicketSummary[] | undefined;
  loading: boolean;
  hideCustomer?: boolean;
  empty?: { title: string; description: string; action?: React.ReactNode };
}) {
  if (!loading && tickets?.length === 0) {
    return (
      <Empty className="border bg-card">
        <EmptyHeader>
          <EmptyMedia variant="icon">
            <TicketIcon />
          </EmptyMedia>
          <EmptyTitle>{empty?.title ?? "Aucun ticket"}</EmptyTitle>
          <EmptyDescription>{empty?.description ?? "Aucun ticket ne correspond à ces critères."}</EmptyDescription>
        </EmptyHeader>
        {empty?.action && <EmptyContent>{empty.action}</EmptyContent>}
      </Empty>
    );
  }

  const columns = hideCustomer ? 5 : 6;

  return (
    <div className="overflow-hidden rounded-lg border bg-card">
      <Table>
        <TableHeader>
          <TableRow className="hover:bg-transparent">
            <TableHead className="w-10">
              <span className="sr-only">Priorité</span>
            </TableHead>
            <TableHead>Ticket</TableHead>
            {!hideCustomer && <TableHead className="hidden md:table-cell">Client</TableHead>}
            <TableHead>Statut</TableHead>
            <TableHead className="hidden lg:table-cell">Assigné à</TableHead>
            <TableHead className="text-right">Mis à jour</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody aria-busy={loading}>
          {!tickets
            ? Array.from({ length: 8 }, (_, index) => (
                <TableRow key={index}>
                  <TableCell colSpan={columns}>
                    <Skeleton className="h-9 w-full" />
                  </TableCell>
                </TableRow>
              ))
            : tickets.map((ticket) => (
                <TableRow key={ticket.id} className="group relative">
                  <TableCell className="align-middle">
                    <TicketPriority priority={ticket.priority.value} />
                  </TableCell>
                  <TableCell className="max-w-0 min-w-56">
                    {/* Lien étiré sur toute la ligne : un clic n'importe où ouvre la fiche. */}
                    <Link
                      href={`/tickets/${ticket.id}`}
                      className="grid gap-0.5 outline-none after:absolute after:inset-0 focus-visible:after:rounded-md focus-visible:after:ring-2 focus-visible:after:ring-ring"
                    >
                      <span className="truncate font-medium group-hover:underline">{ticket.subject}</span>
                      <span className="flex items-center gap-1.5 truncate text-xs text-muted-foreground">
                        <span className="font-mono">{ticket.reference}</span>
                        {ticket.category && (
                          <>
                            <span aria-hidden>·</span>
                            <span className="truncate">
                              {ticket.category.parent ? `${ticket.category.parent.name} › ` : ""}
                              {ticket.category.name}
                            </span>
                          </>
                        )}
                      </span>
                    </Link>
                  </TableCell>
                  {!hideCustomer && (
                    <TableCell className="hidden md:table-cell">
                      <span className="grid leading-tight">
                        <span className="truncate">{ticket.customer?.name}</span>
                        {ticket.customer?.phone && (
                          <span className="font-mono text-xs text-muted-foreground">{ticket.customer.phone}</span>
                        )}
                      </span>
                    </TableCell>
                  )}
                  <TableCell>
                    <TicketStatusBadge status={ticket.status.value} />
                  </TableCell>
                  <TableCell className="hidden lg:table-cell">
                    {ticket.assignee ? (
                      <span className="flex items-center gap-2">
                        <Avatar className="size-6">
                          <AvatarFallback className="text-[10px]">{initials(ticket.assignee.name)}</AvatarFallback>
                        </Avatar>
                        <span className="truncate">{ticket.assignee.name}</span>
                      </span>
                    ) : (
                      <span className="flex items-center gap-2 text-muted-foreground">
                        <UserRoundIcon className="size-4" aria-hidden />
                        Non assigné
                      </span>
                    )}
                  </TableCell>
                  <TableCell className="text-right text-muted-foreground">
                    <Tooltip>
                      <TooltipTrigger asChild>
                        <time
                          dateTime={ticket.updated_at}
                          className={cn("relative z-10 whitespace-nowrap tabular-nums")}
                        >
                          {formatRelative(ticket.updated_at)}
                        </time>
                      </TooltipTrigger>
                      <TooltipContent>{formatDateTime(ticket.updated_at)}</TooltipContent>
                    </Tooltip>
                  </TableCell>
                </TableRow>
              ))}
        </TableBody>
      </Table>
    </div>
  );
}
