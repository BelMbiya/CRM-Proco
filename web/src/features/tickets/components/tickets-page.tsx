"use client";

import { useInfiniteQuery, useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, RotateCwIcon, TicketPlusIcon } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useMemo } from "react";

import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertAction, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Kbd } from "@/components/ui/kbd";
import { Spinner } from "@/components/ui/spinner";
import { meQuery } from "@/features/auth/api";
import { can } from "@/lib/auth/permissions";

import { ticketsQuery } from "../api";
import { type TicketFilters, parseTicketFilters, toTicketSearchParams } from "../filters";

import { ExportButton } from "./export-button";
import { TicketsTable } from "./tickets-table";
import { TicketsToolbar } from "./tickets-toolbar";

function useTicketFilters(): [TicketFilters, (patch: Partial<TicketFilters>) => void] {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const filters = useMemo(() => parseTicketFilters(new URLSearchParams(searchParams.toString())), [searchParams]);

  const update = useCallback(
    (patch: Partial<TicketFilters>) => {
      const query = toTicketSearchParams({ ...filters, ...patch }).toString();
      router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
    },
    [filters, pathname, router],
  );

  return [filters, update];
}

/** File de tickets : conteneur qui relie l'URL (filtres), le cache et l'affichage. */
export function TicketsPage() {
  const { data: actor } = useQuery(meQuery);
  const [filters, setFilters] = useTicketFilters();
  const tickets = useInfiniteQuery(ticketsQuery(filters));
  const list = tickets.data?.pages.flatMap((page) => page.data);

  return (
    <div className="mx-auto grid max-w-7xl gap-6">
      <PageHeader
        title="Tickets"
        description="File de traitement des plaintes, mise à jour automatiquement."
        actions={
          <>
            {can(actor, "tickets.export") && <ExportButton filters={filters} />}
            {can(actor, "tickets.create") && (
              <Button asChild>
                <Link href="/tickets/nouveau">
                  <TicketPlusIcon data-icon="inline-start" />
                  Nouveau ticket
                </Link>
              </Button>
            )}
          </>
        }
      />

      <TicketsToolbar filters={filters} onChange={setFilters} />

      {tickets.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{tickets.error.message}</AlertDescription>
          <AlertAction>
            <Button variant="outline" size="sm" onClick={() => void tickets.refetch()}>
              <RotateCwIcon data-icon="inline-start" />
              Réessayer
            </Button>
          </AlertAction>
        </Alert>
      ) : (
        <>
          <TicketsTable
            keyboardNavigation
            tickets={list}
            loading={tickets.isFetching && !tickets.isFetchingNextPage}
            empty={{
              title: "File vide",
              description: "Aucun ticket ne correspond à cette vue. Bonne nouvelle, ou filtres trop stricts.",
            }}
          />
          <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
            <span aria-live="polite">
              {list && `${list.length} ticket${list.length > 1 ? "s" : ""} affiché${list.length > 1 ? "s" : ""}`}
            </span>
            {tickets.hasNextPage ? (
              <Button
                variant="outline"
                disabled={tickets.isFetchingNextPage}
                onClick={() => void tickets.fetchNextPage()}
              >
                {tickets.isFetchingNextPage && <Spinner data-icon="inline-start" />}
                Charger plus
              </Button>
            ) : (
              <span className="hidden items-center gap-1.5 sm:flex">
                Astuce : <Kbd>Ctrl</Kbd> + <Kbd>K</Kbd> pour aller vite
              </span>
            )}
          </div>
        </>
      )}
    </div>
  );
}
