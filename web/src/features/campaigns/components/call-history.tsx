"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, FileSpreadsheetIcon, FileTextIcon, HistoryIcon } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

import { PaginationBar } from "@/components/data/pagination-bar";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { useCallPv, useCallPvExcel } from "@/features/pv/actions";
import { formatDuration } from "@/lib/format/date";
import { pdfErrorMessage } from "@/lib/pdf/pdfmake";

import { CALLS_PAGE_SIZES, type CallsPage, type ResultFilters, campaignCallsQuery } from "../api";
import { clientName } from "../call";

import { CallsExcelExport } from "./calls-excel-export";

const dateTime = new Intl.DateTimeFormat("fr-FR", {
  day: "numeric",
  month: "short",
  hour: "2-digit",
  minute: "2-digit",
});

/**
 * Historique des appels d'une campagne, les plus récents d'abord, par pages (curseurs côté API),
 * avec le PV de chaque appel et l'export Excel de tous. Le serveur décide du périmètre : tous les appels pour le pilotage, les
 * siens seulement pour un agent. Utilisé dans les résultats (gestionnaire) et au poste d'appel.
 */
export function CallHistory({
  campaignId,
  filters = {},
  title,
  description,
  showAgent,
  exportable,
  emptyText = "Aucun appel passé pour l'instant.",
}: {
  campaignId: string;
  filters?: ResultFilters;
  title: string;
  description?: string;
  /** Colonne « Agent » : utile au pilotage, inutile dans « Mes appels ». */
  showAgent: boolean;
  /** Droit d'exporter tous les PV (pilotage : `campaigns.export` ; agent : ses appels). */
  exportable: boolean;
  emptyText?: string;
}) {
  const filterKey = JSON.stringify(filters);
  const [perPage, setPerPage] = useState<CallsPage["perPage"]>(10);
  // Curseurs des pages déjà ouvertes : « Précédent » dépile. Un autre filtre repart de la première.
  const [trail, setTrail] = useState<{ key: string; cursors: string[] }>({ key: filterKey, cursors: [] });
  const cursors = trail.key === filterKey ? trail.cursors : [];
  const calls = useQuery(campaignCallsQuery(campaignId, filters, { cursor: cursors.at(-1) ?? null, perPage }));
  const callPv = useCallPv(campaignId);
  const callPvExcel = useCallPvExcel(campaignId);
  const [pvFor, setPvFor] = useState<string | null>(null);
  const rows = calls.data?.data ?? [];
  const total = calls.data?.meta.total ?? 0;
  const page = cursors.length + 1;
  const from = (page - 1) * perPage + 1;

  const goTo = (target: number) => {
    // Page en cours de lecture : le curseur affiché est celui de la précédente, on n'avance pas deux fois.
    if (calls.isPlaceholderData) return;
    const next = calls.data?.meta.next_cursor;
    if (target < page) setTrail({ key: filterKey, cursors: cursors.slice(0, -1) });
    else if (next) setTrail({ key: filterKey, cursors: [...cursors, next] });
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <HistoryIcon className="size-4 text-muted-foreground" aria-hidden />
          {title}
        </CardTitle>
        {description && <CardDescription>{description}</CardDescription>}
        {exportable && total > 0 && (
          <CardAction>
            <CallsExcelExport campaignId={campaignId} filters={filters} />
          </CardAction>
        )}
      </CardHeader>
      <CardContent>
        {calls.isError ? (
          <Alert variant="destructive">
            <AlertCircleIcon />
            <AlertDescription>Impossible de charger l&apos;historique des appels.</AlertDescription>
          </Alert>
        ) : calls.isPending ? (
          <Skeleton className="h-40 w-full" />
        ) : rows.length === 0 ? (
          <p className="py-6 text-center text-sm text-muted-foreground">{emptyText}</p>
        ) : (
          <div className="grid gap-3">
            <div className="overflow-x-auto">
              <Table>
                <TableHeader>
                  <TableRow className="hover:bg-transparent">
                    <TableHead>Date</TableHead>
                    {showAgent && <TableHead>Agent</TableHead>}
                    <TableHead>Contact</TableHead>
                    <TableHead>Issue</TableHead>
                    <TableHead className="text-right">Durée</TableHead>
                    <TableHead className="w-24">
                      <span className="sr-only">PV</span>
                    </TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody aria-busy={calls.isFetching}>
                  {rows.map((call) => (
                    <TableRow key={call.id}>
                      <TableCell className="whitespace-nowrap">{dateTime.format(new Date(call.ended_at))}</TableCell>
                      {showAgent && <TableCell>{call.agent.name}</TableCell>}
                      <TableCell>
                        <span className="grid leading-tight">
                          <span className="tabular-nums">{call.contact.phone_display}</span>
                          <span className="text-xs text-muted-foreground">{clientName(call) ?? "Non identifié"}</span>
                        </span>
                      </TableCell>
                      <TableCell>
                        <span className="grid leading-tight">
                          {call.outcome.label}
                          {call.notes && (
                            <span className="line-clamp-1 text-xs text-muted-foreground" title={call.notes}>
                              {call.notes}
                            </span>
                          )}
                        </span>
                      </TableCell>
                      <TableCell className="text-right tabular-nums">{formatDuration(call.duration_seconds)}</TableCell>
                      <TableCell>
                        <div className="flex justify-end">
                          {(
                            [
                              { label: "PDF", action: callPv, Icon: FileTextIcon },
                              { label: "Excel", action: callPvExcel, Icon: FileSpreadsheetIcon },
                            ] as const
                          ).map(({ label, action, Icon }) => {
                            const busy = action.isPending && pvFor === call.id;

                            return (
                              <Button
                                key={label}
                                variant="ghost"
                                size="icon"
                                title={`PV ${label}`}
                                aria-label={`PV ${label} de l'appel au ${call.contact.phone_display}`}
                                disabled={busy}
                                onClick={() => {
                                  setPvFor(call.id);
                                  action.mutate(call.id, { onError: (cause) => toast.error(pdfErrorMessage(cause)) });
                                }}
                              >
                                {busy ? <Spinner /> : <Icon />}
                              </Button>
                            );
                          })}
                        </div>
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
            {total > CALLS_PAGE_SIZES[0] ? (
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2 text-sm text-muted-foreground">
                  <Select
                    value={String(perPage)}
                    onValueChange={(value) => {
                      setPerPage(CALLS_PAGE_SIZES.find((size) => String(size) === value) ?? 10);
                      setTrail({ key: filterKey, cursors: [] });
                    }}
                  >
                    <SelectTrigger size="sm" className="w-20" aria-label="Appels par page">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {CALLS_PAGE_SIZES.map((size) => (
                        <SelectItem key={size} value={String(size)}>
                          {size}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  par page
                </div>
                <PaginationBar
                  page={page}
                  lastPage={Math.ceil(total / perPage)}
                  from={from}
                  to={from + rows.length - 1}
                  total={total}
                  onPage={goTo}
                />
              </div>
            ) : (
              <p className="text-sm text-muted-foreground tabular-nums">{`1–${rows.length} sur ${total}`}</p>
            )}
          </div>
        )}
      </CardContent>
    </Card>
  );
}
