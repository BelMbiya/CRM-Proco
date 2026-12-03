"use client";

import { useInfiniteQuery, useQuery } from "@tanstack/react-query";
import {
  LanguagesIcon,
  ArrowLeftIcon,
  MailIcon,
  PhoneIncomingIcon,
  PencilIcon,
  PhoneIcon,
  SearchXIcon,
  StarIcon,
  StickyNoteIcon,
  TicketPlusIcon,
} from "lucide-react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";

import { useCustomerLanguages } from "@/components/brand/branding-context";
import { Alert, AlertAction, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { meQuery } from "@/features/auth/api";
import { ticketsQuery } from "@/features/tickets/api";
import { TicketsTable } from "@/features/tickets/components/tickets-table";
import { DEFAULT_TICKET_FILTERS } from "@/features/tickets/filters";
import { isOpen } from "@/features/tickets/model";
import { isApiError } from "@/lib/api/errors";
import { can } from "@/lib/auth/permissions";
import { formatDateTime } from "@/lib/format/date";
import { initials } from "@/lib/format/initials";

import { customerQuery } from "../api";
import { languageLabel } from "../languages";

import { CustomerFormDialog } from "./customer-form-dialog";

function BackLink() {
  return (
    <Button asChild variant="ghost" size="sm" className="-ml-2 w-fit text-muted-foreground">
      <Link href="/clients">
        <ArrowLeftIcon data-icon="inline-start" />
        Clients
      </Link>
    </Button>
  );
}

/**
 * Fiche client 360° : coordonnées, notes, plaintes en cours puis historique (la règle de
 * visibilité des tickets s'applique, côté API).
 *
 * « Mode appel » (`?appel=1`, arrivée depuis l'identification d'un appelant connu) : un bandeau
 * rappelle à l'agent de vérifier d'abord les plaintes en cours — un client rappelle souvent pour
 * un ticket existant — avant d'en créer un nouveau.
 */
export function CustomerDetail({ id }: { id: string }) {
  const { data: actor } = useQuery(meQuery);
  const languages = useCustomerLanguages();
  const customer = useQuery(customerQuery(id));
  const [editing, setEditing] = useState(false);

  const canSeeTickets = can(actor, "tickets.view");
  const tickets = useInfiniteQuery({
    ...ticketsQuery({ ...DEFAULT_TICKET_FILTERS, status: "all", customer: id }),
    enabled: canSeeTickets,
    refetchInterval: false,
  });
  const ticketList = tickets.data?.pages.flatMap((page) => page.data);
  const openTickets = ticketList?.filter((ticket) => isOpen(ticket.status.value));
  const pastTickets = ticketList?.filter((ticket) => !isOpen(ticket.status.value));
  const openCount = openTickets?.length ?? 0;
  const callMode = useSearchParams().get("appel") === "1";

  if (customer.isError && isApiError(customer.error) && customer.error.status === 404) {
    return (
      <div className="mx-auto grid max-w-5xl gap-6">
        <BackLink />
        <Empty className="border">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <SearchXIcon />
            </EmptyMedia>
            <EmptyTitle>Client introuvable</EmptyTitle>
            <EmptyDescription>Cette fiche n&apos;existe pas ou le lien est incorrect.</EmptyDescription>
          </EmptyHeader>
          <EmptyContent>
            <Button asChild variant="outline">
              <Link href="/clients">Retour aux clients</Link>
            </Button>
          </EmptyContent>
        </Empty>
      </div>
    );
  }

  if (!customer.data) {
    return (
      <div className="mx-auto grid max-w-5xl gap-6">
        <BackLink />
        <Skeleton className="h-16 w-80" />
        <div className="grid gap-6 lg:grid-cols-[20rem_1fr]">
          <Skeleton className="h-64" />
          <Skeleton className="h-64" />
        </div>
      </div>
    );
  }

  const data = customer.data;

  return (
    <div className="mx-auto grid max-w-5xl gap-6">
      <BackLink />

      <header className="flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-center gap-4">
          <Avatar className="size-14">
            <AvatarFallback className="text-base">{initials(data.name)}</AvatarFallback>
          </Avatar>
          <div className="grid gap-1">
            <h1 className="text-2xl font-semibold tracking-tight">{data.name}</h1>
            <p className="text-muted-foreground">
              {ticketList ? (
                <>
                  {ticketList.length} ticket{ticketList.length > 1 ? "s" : ""}
                  {openCount > 0 && ` · ${openCount} ouvert${openCount > 1 ? "s" : ""}`}
                </>
              ) : (
                "Fiche client"
              )}
            </p>
          </div>
        </div>
        <div className="flex flex-wrap gap-2">
          {can(actor, "customers.update") && (
            <Button variant="outline" onClick={() => setEditing(true)}>
              <PencilIcon data-icon="inline-start" />
              Modifier
            </Button>
          )}
          {can(actor, "tickets.create") && (
            <Button asChild>
              <Link href={`/tickets/nouveau?client=${data.id}`}>
                <TicketPlusIcon data-icon="inline-start" />
                Nouveau ticket
              </Link>
            </Button>
          )}
        </div>
      </header>

      {callMode && (
        <Alert className="border-primary/40 bg-primary/5">
          <PhoneIncomingIcon />
          <AlertTitle>Appel de {data.name}</AlertTitle>
          <AlertDescription>
            {openCount > 0
              ? `${openCount} plainte${openCount > 1 ? "s" : ""} en cours. S'il rappelle pour l'une d'elles, ouvrez-la ; sinon, créez un nouveau ticket.`
              : "Aucune plainte en cours pour ce client : enregistrez sa demande dans un nouveau ticket."}
          </AlertDescription>
          {can(actor, "tickets.create") && (
            <AlertAction>
              <Button asChild size="sm">
                <Link href={`/tickets/nouveau?client=${data.id}`}>
                  <TicketPlusIcon data-icon="inline-start" />
                  Nouveau ticket
                </Link>
              </Button>
            </AlertAction>
          )}
        </Alert>
      )}

      <div className="grid items-start gap-6 lg:grid-cols-[20rem_1fr]">
        <Card>
          <CardHeader>
            <CardTitle>Coordonnées</CardTitle>
          </CardHeader>
          <CardContent className="grid gap-5">
            <section className="grid gap-2" aria-label="Téléphones">
              {data.phones?.map((phone) => (
                <div key={phone.number} className="flex items-center gap-2.5">
                  <PhoneIcon className="size-4 text-muted-foreground" aria-hidden />
                  <a href={`tel:${phone.number}`} className="font-mono text-sm hover:underline">
                    {phone.display}
                  </a>
                  {phone.is_primary && (
                    <StarIcon className="size-3.5 fill-current text-warning" aria-label="Numéro principal" />
                  )}
                </div>
              ))}
            </section>

            <div className="flex items-center gap-2.5 text-sm">
              <MailIcon className="size-4 text-muted-foreground" aria-hidden />
              {data.email ? (
                <a href={`mailto:${data.email}`} className="truncate hover:underline">
                  {data.email}
                </a>
              ) : (
                <span className="text-muted-foreground">Aucune adresse e-mail</span>
              )}
            </div>

            <div className="flex items-center gap-2.5 text-sm">
              <LanguagesIcon className="size-4 text-muted-foreground" aria-hidden />
              <span className="sr-only">Langue préférée :</span>
              {data.preferred_language ? (
                <span>{languageLabel(languages, data.preferred_language)}</span>
              ) : (
                <span className="text-muted-foreground">Langue préférée non renseignée</span>
              )}
            </div>

            <section className="grid gap-1.5">
              <h2 className="flex items-center gap-2 text-sm font-medium">
                <StickyNoteIcon className="size-4 text-muted-foreground" aria-hidden />
                Notes
              </h2>
              {/* Texte brut : jamais interprété comme du HTML. */}
              <p className="text-sm whitespace-pre-line text-muted-foreground">
                {data.notes ?? "Aucune note pour ce client."}
              </p>
            </section>

            {data.created_at && (
              <p className="border-t pt-4 text-xs text-muted-foreground">
                Fiche créée le {formatDateTime(data.created_at)}
              </p>
            )}
          </CardContent>
        </Card>

        {canSeeTickets && (
          <div className="grid gap-8">
            <section className="grid gap-3" aria-labelledby="customer-open-tickets">
              <div className="grid gap-0.5">
                <h2 id="customer-open-tickets" className="text-lg font-semibold">
                  Plaintes en cours
                </h2>
                <CardDescription>Tickets non résolus : à vérifier en premier pendant un appel.</CardDescription>
              </div>
              <TicketsTable
                tickets={openTickets}
                loading={tickets.isFetching}
                hideCustomer
                empty={{
                  title: "Aucune plainte en cours",
                  description: "Tous les tickets de ce client sont résolus, clos ou annulés.",
                  action: can(actor, "tickets.create") && (
                    <Button asChild variant="outline">
                      <Link href={`/tickets/nouveau?client=${data.id}`}>Créer un ticket</Link>
                    </Button>
                  ),
                }}
              />
            </section>

            <section className="grid gap-3" aria-labelledby="customer-tickets">
              <div className="grid gap-0.5">
                <h2 id="customer-tickets" className="text-lg font-semibold">
                  Historique des plaintes
                </h2>
                <CardDescription>Tickets résolus, clos ou annulés, des plus récents aux plus anciens.</CardDescription>
              </div>
              <TicketsTable
                tickets={pastTickets}
                loading={tickets.isFetching}
                hideCustomer
                empty={{ title: "Aucun historique", description: "Aucune plainte terminée pour ce client." }}
              />
              {tickets.hasNextPage && (
                <Button
                  variant="outline"
                  disabled={tickets.isFetchingNextPage}
                  onClick={() => void tickets.fetchNextPage()}
                >
                  {tickets.isFetchingNextPage && <Spinner data-icon="inline-start" />}
                  Charger plus
                </Button>
              )}
            </section>
          </div>
        )}
      </div>

      <CustomerFormDialog open={editing} onOpenChange={setEditing} customer={data} />
    </div>
  );
}
