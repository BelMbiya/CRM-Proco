"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, RotateCwIcon, SearchIcon, UserPlusIcon, UsersRoundIcon } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useMemo, useState } from "react";

import { PaginationBar } from "@/components/data/pagination-bar";
import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertAction, AlertDescription } from "@/components/ui/alert";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { meQuery } from "@/features/auth/api";
import { can } from "@/lib/auth/permissions";
import { formatShortDateTime } from "@/lib/format/date";
import { initials } from "@/lib/format/initials";

import { customersQuery } from "../api";
import { type CustomerFilters, parseCustomerFilters, toCustomerSearchParams, withCustomerFilter } from "../filters";
import { knownCallerHref } from "@/features/tickets/machines/new-ticket-machine";

import { primaryPhone } from "../model";

import { CallerLookup } from "./caller-lookup";
import { CustomerFormDialog } from "./customer-form-dialog";

const SEARCH_DELAY_MS = 300;

function useCustomerFilters(): [CustomerFilters, (patch: Partial<CustomerFilters>) => void] {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const filters = useMemo(() => parseCustomerFilters(new URLSearchParams(searchParams.toString())), [searchParams]);

  const update = useCallback(
    (patch: Partial<CustomerFilters>) => {
      const query = toCustomerSearchParams(withCustomerFilter(filters, patch)).toString();
      router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
    },
    [filters, pathname, router],
  );

  return [filters, update];
}

/** Recherche différée : une requête quand l'agent marque une pause, pas une par frappe. */
function SearchField({ value, onChange }: { value: string; onChange: (value: string) => void }) {
  const [draft, setDraft] = useState(value);
  const [lastValue, setLastValue] = useState(value);

  if (value !== lastValue) {
    setLastValue(value);
    if (value !== draft) setDraft(value);
  }

  useEffect(() => {
    if (draft === value) return;
    const timer = window.setTimeout(() => onChange(draft), SEARCH_DELAY_MS);

    return () => window.clearTimeout(timer);
  }, [draft, value, onChange]);

  return (
    <div className="relative w-full sm:w-80">
      <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
      <Input
        type="search"
        aria-label="Rechercher un client"
        placeholder="Nom, e-mail ou numéro complet"
        className="pl-8"
        maxLength={160}
        value={draft}
        onChange={(event) => setDraft(event.target.value)}
      />
    </div>
  );
}

export function CustomersPage() {
  const router = useRouter();
  const { data: actor } = useQuery(meQuery);
  const [filters, setFilters] = useCustomerFilters();
  const customers = useQuery(customersQuery(filters));
  const [creating, setCreating] = useState<{ phone: string } | null>(null);

  const canCreate = can(actor, "customers.create");

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      <PageHeader
        title="Clients"
        description="Fiches clients et historique de leurs plaintes."
        actions={
          canCreate && (
            <Button onClick={() => setCreating({ phone: "" })}>
              <UserPlusIcon data-icon="inline-start" />
              Nouvelle fiche
            </Button>
          )
        }
      />

      <Card>
        <CardHeader>
          <CardTitle>Identifier un appelant</CardTitle>
          <CardDescription>Retrouvez la fiche en une saisie, ou créez-la si le numéro est inconnu.</CardDescription>
        </CardHeader>
        <CardContent>
          <CallerLookup
            onFound={(customer) => router.push(knownCallerHref(customer))}
            onNotFound={(phone) => (canCreate ? setCreating({ phone }) : undefined)}
          />
        </CardContent>
      </Card>

      <div className="flex flex-wrap items-center gap-2">
        <SearchField value={filters.search} onChange={(search) => setFilters({ search })} />
      </div>

      {customers.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{customers.error.message}</AlertDescription>
          <AlertAction>
            <Button variant="outline" size="sm" onClick={() => void customers.refetch()}>
              <RotateCwIcon data-icon="inline-start" />
              Réessayer
            </Button>
          </AlertAction>
        </Alert>
      ) : !customers.isFetching && customers.data?.data.length === 0 ? (
        <Empty className="border bg-card">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <UsersRoundIcon />
            </EmptyMedia>
            <EmptyTitle>Aucun client</EmptyTitle>
            <EmptyDescription>
              {filters.search ? "Aucune fiche ne correspond à cette recherche." : "Aucune fiche client pour l'instant."}
            </EmptyDescription>
          </EmptyHeader>
        </Empty>
      ) : (
        <>
          <div className="overflow-hidden rounded-lg border bg-card">
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead>Client</TableHead>
                  <TableHead>Téléphone principal</TableHead>
                  <TableHead className="hidden md:table-cell">E-mail</TableHead>
                  <TableHead className="hidden text-right lg:table-cell">Créée le</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody aria-busy={customers.isFetching}>
                {!customers.data
                  ? Array.from({ length: 6 }, (_, index) => (
                      <TableRow key={index}>
                        <TableCell colSpan={4}>
                          <Skeleton className="h-8 w-full" />
                        </TableCell>
                      </TableRow>
                    ))
                  : customers.data.data.map((customer) => (
                      <TableRow key={customer.id} className="group relative">
                        <TableCell>
                          <Link
                            href={`/clients/${customer.id}`}
                            className="flex items-center gap-3 outline-none after:absolute after:inset-0 focus-visible:after:rounded-md focus-visible:after:ring-2 focus-visible:after:ring-ring"
                          >
                            <Avatar className="size-8">
                              <AvatarFallback className="text-xs">{initials(customer.name)}</AvatarFallback>
                            </Avatar>
                            <span className="font-medium group-hover:underline">{customer.name}</span>
                          </Link>
                        </TableCell>
                        <TableCell className="font-mono text-sm">{primaryPhone(customer)?.display ?? "—"}</TableCell>
                        <TableCell className="hidden text-muted-foreground md:table-cell">
                          {customer.email ?? "—"}
                        </TableCell>
                        <TableCell className="hidden text-right text-muted-foreground tabular-nums lg:table-cell">
                          {customer.created_at ? formatShortDateTime(customer.created_at) : "—"}
                        </TableCell>
                      </TableRow>
                    ))}
              </TableBody>
            </Table>
          </div>
          {customers.data && (
            <PaginationBar
              page={customers.data.meta.current_page}
              lastPage={customers.data.meta.last_page}
              from={customers.data.meta.from}
              to={customers.data.meta.to}
              total={customers.data.meta.total}
              onPage={(page) => setFilters({ page })}
            />
          )}
        </>
      )}

      <CustomerFormDialog
        open={creating !== null}
        initialPhone={creating?.phone}
        onOpenChange={(open) => !open && setCreating(null)}
        onSaved={(customer) => router.push(`/clients/${customer.id}`)}
      />
    </div>
  );
}
