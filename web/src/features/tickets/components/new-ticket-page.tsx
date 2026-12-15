"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeftIcon, CheckIcon, PhoneIcon, RefreshCwIcon, UserPlusIcon } from "lucide-react";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useReducer, useState } from "react";

import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { ActivityStrip } from "@/features/activity/components/activity-strip";
import { meQuery } from "@/features/auth/api";
import { customerQuery } from "@/features/customers/api";
import { CallerLookup } from "@/features/customers/components/caller-lookup";
import { CustomerFormDialog } from "@/features/customers/components/customer-form-dialog";
import { primaryPhone } from "@/features/customers/model";
import { can } from "@/lib/auth/permissions";
import { initials } from "@/lib/format/initials";
import { cn } from "@/lib/utils";

import {
  initialNewTicketState,
  knownCallerHref,
  newTicketTransition,
  stepNumber,
} from "../machines/new-ticket-machine";

import { TicketForm } from "./ticket-form";

const ULID = /^[0-9a-hjkmnp-tv-z]{26}$/i;

function Stepper({ current }: { current: 1 | 2 }) {
  const steps = ["Identifier l'appelant", "Décrire la plainte"];

  return (
    <ol className="flex items-center gap-3 text-sm" aria-label="Étapes">
      {steps.map((label, index) => {
        const number = index + 1;
        const done = number < current;
        const active = number === current;

        return (
          <li key={label} className="flex items-center gap-3" aria-current={active ? "step" : undefined}>
            {index > 0 && <span aria-hidden className={cn("h-px w-8", done || active ? "bg-primary" : "bg-border")} />}
            <span
              className={cn(
                "flex size-6 items-center justify-center rounded-full border text-xs font-semibold",
                done && "border-primary bg-primary text-primary-foreground",
                active && "border-primary text-primary",
                !done && !active && "text-muted-foreground",
              )}
            >
              {done ? <CheckIcon className="size-3.5" aria-hidden /> : number}
            </span>
            <span className={cn(active ? "font-medium text-foreground" : "text-muted-foreground")}>{label}</span>
          </li>
        );
      })}
    </ol>
  );
}

/**
 * Parcours « nouvel appel » piloté par la machine à états `new-ticket-machine`.
 * Appelant connu → sa fiche (historique des plaintes) ; inconnu → fiche puis ticket.
 * `?client={ulid}` (bouton « Nouveau ticket » de la fiche) passe directement à l'étape 2.
 */
export function NewTicketPage() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const preselected = searchParams.get("client");
  const preselectedId = preselected && ULID.test(preselected) ? preselected.toLowerCase() : null;

  const { data: actor } = useQuery(meQuery);
  const preselectedCustomer = useQuery({ ...customerQuery(preselectedId ?? ""), enabled: preselectedId !== null });
  const [state, dispatch] = useReducer(newTicketTransition, undefined, () => initialNewTicketState());
  const [creatingOpen, setCreatingOpen] = useState(false);

  // Client transmis par l'URL : chargé une fois, puis traité comme une identification réussie.
  const loaded = preselectedCustomer.data;
  useEffect(() => {
    if (loaded) dispatch({ type: "CUSTOMER_SELECTED", customer: loaded });
  }, [loaded]);

  const canCreateCustomer = can(actor, "customers.create");

  return (
    <div className="mx-auto grid max-w-3xl gap-6">
      <Button asChild variant="ghost" size="sm" className="-ml-2 w-fit text-muted-foreground">
        <Link href="/tickets">
          <ArrowLeftIcon data-icon="inline-start" />
          Tickets
        </Link>
      </Button>

      <PageHeader title="Nouveau ticket" description="Enregistrez la plainte pendant l'appel." />
      <ActivityStrip />
      <Stepper current={stepNumber(state)} />

      {preselectedId && preselectedCustomer.isPending ? (
        <Skeleton className="h-40 w-full" />
      ) : state.step !== "details" ? (
        <Card>
          <CardHeader>
            <CardTitle>Qui appelle ?</CardTitle>
            <CardDescription>
              Client connu : sa fiche et ses plaintes s&apos;ouvrent. Numéro inconnu : créez la fiche, puis le ticket.
            </CardDescription>
          </CardHeader>
          <CardContent className="grid gap-4">
            <CallerLookup
              autoFocus
              initialPhone={state.phone}
              onFound={(customer) => router.push(knownCallerHref(customer))}
              onNotFound={(phone) => {
                dispatch({ type: "NOT_FOUND", phone });
                if (canCreateCustomer) setCreatingOpen(true);
              }}
            />

            {state.step === "create-customer" && (
              <Alert>
                <UserPlusIcon />
                <AlertTitle>Numéro inconnu</AlertTitle>
                <AlertDescription>
                  {canCreateCustomer ? (
                    <>
                      Aucun client n&apos;a ce numéro. Créez sa fiche pour continuer.{" "}
                      <Button variant="link" className="h-auto p-0" onClick={() => setCreatingOpen(true)}>
                        Créer la fiche client
                      </Button>
                    </>
                  ) : (
                    "Aucun client n'a ce numéro, et vous n'avez pas le droit de créer une fiche."
                  )}
                </AlertDescription>
              </Alert>
            )}
          </CardContent>
        </Card>
      ) : (
        <>
          <Card size="sm">
            <CardContent className="flex flex-wrap items-center justify-between gap-3">
              <div className="flex items-center gap-3">
                <Avatar className="size-10">
                  <AvatarFallback>{initials(state.customer.name)}</AvatarFallback>
                </Avatar>
                <div className="grid leading-tight">
                  <Link href={`/clients/${state.customer.id}`} className="font-medium hover:underline">
                    {state.customer.name}
                  </Link>
                  <span className="flex items-center gap-1.5 font-mono text-xs text-muted-foreground">
                    <PhoneIcon className="size-3" aria-hidden />
                    {primaryPhone(state.customer)?.display}
                  </span>
                </div>
              </div>
              <Button variant="ghost" size="sm" onClick={() => dispatch({ type: "CHANGE_CUSTOMER" })}>
                <RefreshCwIcon data-icon="inline-start" />
                Changer de client
              </Button>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>Plainte</CardTitle>
              <CardDescription>
                La référence est attribuée à l&apos;enregistrement ; communiquez-la au client.
              </CardDescription>
            </CardHeader>
            <CardContent>
              <TicketForm
                key={state.customer.id}
                customer={state.customer}
                canRoute={can(actor, "tickets.assign")}
                onCreated={(ticket) => router.push(`/tickets/${ticket.id}`)}
              />
            </CardContent>
          </Card>
        </>
      )}

      {state.step === "create-customer" && (
        <CustomerFormDialog
          open={creatingOpen}
          onOpenChange={setCreatingOpen}
          initialPhone={state.phone}
          onSaved={(customer) => dispatch({ type: "CUSTOMER_CREATED", customer })}
        />
      )}
    </div>
  );
}
