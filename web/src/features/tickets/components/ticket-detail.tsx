"use client";

import { useQuery } from "@tanstack/react-query";
import { useEffect, useSyncExternalStore } from "react";
import { ArrowLeftIcon, CopyIcon, PhoneIcon, RadioIcon, SearchXIcon, XIcon } from "lucide-react";
import Link from "next/link";
import { toast } from "sonner";

import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Separator } from "@/components/ui/separator";
import { Skeleton } from "@/components/ui/skeleton";
import { useMarkTicketSeen, useUnreadTickets } from "@/features/notifications/api";
import { isApiError } from "@/lib/api/errors";
import { describeRemoteChange, remoteChanges } from "@/lib/realtime/remote-changes";
import { formatDateTime } from "@/lib/format/date";
import { initials } from "@/lib/format/initials";

import { ticketQuery } from "../api";
import { CHANNEL_LABELS, type TicketChannel, type TicketDetail as Ticket } from "../model";

import { CommentComposer } from "./comment-composer";
import { SlaIndicator } from "./sla-indicator";
import { TicketActions } from "./ticket-actions";
import { TicketPriority, TicketStatusBadge } from "./ticket-badges";
import { TicketPvButton } from "./ticket-pv-button";
import { TicketTimeline } from "./ticket-timeline";

/**
 * « Awa Diallo a changé le statut » : un collègue vient d'agir sur ce ticket (temps réel).
 * La fiche est déjà rechargée ; le bandeau évite la surprise et explique le changement.
 */
function RemoteChangeBanner({ ticketId }: { ticketId: string }) {
  const change = useSyncExternalStore(
    remoteChanges.subscribe,
    () => remoteChanges.get(ticketId),
    () => null,
  );

  if (!change) return null;

  return (
    <div role="status" className="flex items-center gap-2 rounded-md border border-info/40 bg-info/8 px-3 py-2 text-sm">
      <RadioIcon className="size-4 shrink-0 text-info" aria-hidden />
      <span className="flex-1">{describeRemoteChange(change)} — la fiche est à jour.</span>
      <Button
        variant="ghost"
        size="icon"
        className="size-7"
        aria-label="Masquer"
        onClick={() => remoteChanges.dismiss(ticketId)}
      >
        <XIcon />
      </Button>
    </div>
  );
}

function BackLink() {
  return (
    <Button asChild variant="ghost" size="sm" className="-ml-2 w-fit text-muted-foreground">
      <Link href="/tickets">
        <ArrowLeftIcon data-icon="inline-start" />
        Tickets
      </Link>
    </Button>
  );
}

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="grid grid-cols-[8.5rem_1fr] items-baseline gap-3 text-sm">
      <dt className="text-muted-foreground">{label}</dt>
      <dd className="min-w-0">{children}</dd>
    </div>
  );
}

function Person({ person, empty }: { person: Ticket["assignee"] | undefined; empty: string }) {
  if (!person) return <span className="text-muted-foreground">{empty}</span>;

  return (
    <span className="flex items-center gap-2">
      <Avatar className="size-5">
        <AvatarFallback className="text-[9px]">{initials(person.name)}</AvatarFallback>
      </Avatar>
      <span className="truncate">{person.name}</span>
    </span>
  );
}

function TicketFacts({ ticket }: { ticket: Ticket }) {
  const channel = ticket.channel.value as TicketChannel;

  return (
    <div className="grid gap-6">
      <Card size="sm">
        <CardHeader>
          <CardTitle>Client</CardTitle>
        </CardHeader>
        <CardContent className="grid gap-2">
          {ticket.customer && (
            <>
              <Link href={`/clients/${ticket.customer.id}`} className="font-medium hover:underline">
                {ticket.customer.name}
              </Link>
              {ticket.customer.phone && (
                <a
                  href={`tel:${ticket.customer.phone}`}
                  className="flex items-center gap-2 text-sm text-muted-foreground tabular-nums hover:text-foreground"
                >
                  <PhoneIcon className="size-3.5" aria-hidden />
                  {ticket.customer.phone_display ?? ticket.customer.phone}
                </a>
              )}
            </>
          )}
        </CardContent>
      </Card>

      <Card size="sm">
        <CardHeader>
          <CardTitle>Détails</CardTitle>
        </CardHeader>
        <CardContent>
          <dl className="grid gap-3">
            <Fact label="Priorité">
              <TicketPriority priority={ticket.priority.value} withLabel />
            </Fact>
            <Fact label="Catégorie">
              {ticket.category ? (
                <>
                  {ticket.category.parent && (
                    <span className="text-muted-foreground">{ticket.category.parent.name} › </span>
                  )}
                  {ticket.category.name}
                </>
              ) : (
                "—"
              )}
            </Fact>
            <Fact label="Canal">{CHANNEL_LABELS[channel] ?? ticket.channel.label}</Fact>
            <Fact label="Équipe">{ticket.team?.name ?? "—"}</Fact>
            <Fact label="Assigné à">
              <Person person={ticket.assignee} empty="Non assigné" />
            </Fact>
            <Fact label="Créé par">
              <Person person={ticket.created_by} empty="—" />
            </Fact>
            <Separator />
            <Fact label="Créé le">
              <time dateTime={ticket.created_at}>{formatDateTime(ticket.created_at)}</time>
            </Fact>
            <Fact label="Première réponse">
              {ticket.first_response_at ? (
                <>
                  <time dateTime={ticket.first_response_at}>{formatDateTime(ticket.first_response_at)}</time>
                  {ticket.channel.value === "phone" && ticket.first_response_at === ticket.created_at && (
                    <span className="block text-xs text-muted-foreground">À l&apos;ouverture, par téléphone</span>
                  )}
                </>
              ) : ticket.sla ? (
                <SlaIndicator clock={ticket.sla.first_response} />
              ) : (
                <span className="text-muted-foreground">En attente</span>
              )}
            </Fact>
            {ticket.sla && (
              <Fact label="Résolution (SLA)">
                <SlaIndicator clock={ticket.sla.resolution} />
              </Fact>
            )}
            {ticket.resolved_at && (
              <Fact label="Résolu le">
                <time dateTime={ticket.resolved_at}>{formatDateTime(ticket.resolved_at)}</time>
              </Fact>
            )}
            {ticket.closed_at && (
              <Fact label="Terminé le">
                <time dateTime={ticket.closed_at}>{formatDateTime(ticket.closed_at)}</time>
              </Fact>
            )}
            {ticket.reopened_count > 0 && <Fact label="Réouvertures">{ticket.reopened_count}</Fact>}
          </dl>
        </CardContent>
      </Card>
    </div>
  );
}

/**
 * Fiche ticket : en-tête (référence, statut), actions autorisées par l'API, description,
 * échange client / note interne, chronologie complète ; colonne latérale client et détails.
 */
export function TicketDetail({ id }: { id: string }) {
  const ticket = useQuery(ticketQuery(id));
  const unread = useUnreadTickets();
  const { mutate: markSeen } = useMarkTicketSeen();
  const loadedId = ticket.data?.id;

  // Ouvrir le ticket (chargé avec succès) le retire de la pastille ; une nouveauté arrivée
  // pendant la consultation est elle aussi considérée comme vue.
  useEffect(() => {
    if (loadedId && unread.has(loadedId)) markSeen(loadedId);
  }, [loadedId, unread, markSeen]);

  if (ticket.isError && isApiError(ticket.error) && ticket.error.status === 404) {
    return (
      <div className="mx-auto grid max-w-6xl gap-6">
        <BackLink />
        <Empty className="border">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <SearchXIcon />
            </EmptyMedia>
            <EmptyTitle>Ticket introuvable</EmptyTitle>
            <EmptyDescription>
              Ce ticket n&apos;existe pas, ou il ne fait pas partie de votre périmètre.
            </EmptyDescription>
          </EmptyHeader>
          <EmptyContent>
            <Button asChild variant="outline">
              <Link href="/tickets">Retour à la file</Link>
            </Button>
          </EmptyContent>
        </Empty>
      </div>
    );
  }

  if (!ticket.data) {
    return (
      <div className="mx-auto grid max-w-6xl gap-6">
        <BackLink />
        <Skeleton className="h-20 w-2/3" />
        <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
          <Skeleton className="h-96" />
          <Skeleton className="h-96" />
        </div>
      </div>
    );
  }

  const data = ticket.data;

  const copyReference = async () => {
    try {
      await navigator.clipboard.writeText(data.reference);
      toast.success(`Référence ${data.reference} copiée.`);
    } catch {
      toast.error("Copie impossible : sélectionnez la référence manuellement.");
    }
  };

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      <BackLink />

      <header className="grid gap-4">
        <div className="grid gap-2">
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={() => void copyReference()}
              className="inline-flex items-center gap-1.5 rounded-md font-mono text-sm text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
              aria-label={`Copier la référence ${data.reference}`}
            >
              {data.reference}
              <CopyIcon className="size-3.5" aria-hidden />
            </button>
            <TicketStatusBadge status={data.status.value} />
            <TicketPvButton ticketId={data.id} reference={data.reference} />
          </div>
          <h1 className="text-2xl font-semibold tracking-tight text-balance">{data.subject}</h1>
        </div>
        <RemoteChangeBanner ticketId={data.id} />
        <TicketActions ticket={data} />
      </header>

      <div className="grid items-start gap-6 lg:grid-cols-[1fr_20rem]">
        <div className="grid min-w-0 gap-6">
          <Card>
            <CardHeader>
              <CardTitle>Description</CardTitle>
            </CardHeader>
            <CardContent>
              {/* Texte brut : jamais interprété comme du HTML. */}
              <p className="text-sm leading-relaxed whitespace-pre-line">{data.description}</p>
            </CardContent>
          </Card>

          <section className="grid gap-4" aria-labelledby="ticket-activity">
            <h2 id="ticket-activity" className="text-lg font-semibold">
              Activité
            </h2>
            {data.abilities.comment && <CommentComposer ticketId={data.id} />}
            <TicketTimeline ticketId={data.id} />
          </section>
        </div>

        <aside className="lg:sticky lg:top-20">
          <TicketFacts ticket={data} />
        </aside>
      </div>
    </div>
  );
}
