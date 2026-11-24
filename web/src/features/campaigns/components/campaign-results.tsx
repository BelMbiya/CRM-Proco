"use client";

import { useInfiniteQuery, useQuery } from "@tanstack/react-query";
import {
  AlertCircleIcon,
  BookOpenIcon,
  FileSpreadsheetIcon,
  FileTextIcon,
  PhoneCallIcon,
  PhoneOffIcon,
  ThumbsDownIcon,
  ThumbsUpIcon,
  XIcon,
} from "lucide-react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";

import { StatTile } from "@/components/data/stat-tile";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { meQuery } from "@/features/auth/api";
import { BarList } from "@/features/dashboard/components/bar-list";
import { useCallPv, useCallsBook } from "@/features/pv/actions";
import { downloadFile } from "@/lib/api/download";
import { isApiError } from "@/lib/api/errors";
import { can } from "@/lib/auth/permissions";
import { API_URL } from "@/lib/env";
import { formatDuration } from "@/lib/format/date";

import {
  type CallOutcome,
  type ResultFilters,
  campaignCallsQuery,
  campaignExportQuery,
  campaignReportQuery,
  useRequestCampaignExport,
} from "../api";
import { OUTCOMES } from "../call";
import { parseResultFilters, toResultSearchParams } from "../model";

const ALL = "all";
const dateTime = new Intl.DateTimeFormat("fr-FR", {
  day: "numeric",
  month: "short",
  hour: "2-digit",
  minute: "2-digit",
});
const percent = (part: number, total: number) => (total === 0 ? "—" : `${Math.round((part / total) * 100)} %`);

function errorText(cause: unknown, fallback: string): string {
  return isApiError(cause) ? (cause.detail ?? cause.message) : cause instanceof Error ? cause.message : fallback;
}

/** Export Excel : demande, suivi (relu toutes les 2 s), téléchargement automatique quand il est prêt. */
function ExcelExport({ campaignId, filters }: { campaignId: string; filters: ResultFilters }) {
  const request = useRequestCampaignExport(campaignId);
  const [exportId, setExportId] = useState<string | null>(null);
  const status = useQuery({ ...campaignExportQuery(campaignId, exportId ?? ""), enabled: exportId !== null });
  // Exports déjà traités : un même export n'est téléchargé (ou signalé en échec) qu'une seule fois,
  // même si l'effet est rejoué (mode strict, nouveau rendu).
  const handled = useRef(new Set<string>());
  const state = status.data?.status;

  useEffect(() => {
    if (!exportId || handled.current.has(exportId) || (state !== "ready" && state !== "failed")) return;
    handled.current.add(exportId);

    if (state === "failed") {
      toast.error(status.data?.error ?? "L'export a échoué.");
      return;
    }
    const rows = status.data?.row_count ?? 0;
    downloadFile(`${API_URL}/v1/campaigns/${campaignId}/exports/${exportId}/download`, "resultats.xlsx")
      .then(() => toast.success(`Export prêt : ${rows} appel(s).`))
      .catch((cause: unknown) => toast.error(errorText(cause, "Téléchargement impossible.")));
  }, [campaignId, exportId, state, status.data]);

  const busy = request.isPending || (exportId !== null && state !== "ready" && state !== "failed");

  return (
    <Button
      variant="outline"
      disabled={busy}
      onClick={() =>
        request.mutate(filters, {
          onSuccess: (created) => setExportId(created.id),
          onError: (cause) => toast.error(errorText(cause, "Export impossible.")),
        })
      }
    >
      {busy ? <Spinner data-icon="inline-start" /> : <FileSpreadsheetIcon data-icon="inline-start" />}
      {busy ? "Préparation…" : "Exporter (Excel)"}
    </Button>
  );
}

/**
 * Résultats d'une campagne (US-3.6 à US-3.8) : filtres dans l'URL, indicateurs, répartition des
 * réponses par question, productivité par agent, appels passés avec leur PV, recueil PDF et export.
 */
export function CampaignResults({ campaignId }: { campaignId: string }) {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const filters = useMemo(() => parseResultFilters(new URLSearchParams(searchParams.toString())), [searchParams]);
  const { data: user } = useQuery(meQuery);

  const report = useQuery(campaignReportQuery(campaignId, filters));
  const calls = useInfiniteQuery(campaignCallsQuery(campaignId, filters));
  const callPv = useCallPv(campaignId);
  const book = useCallsBook(campaignId);
  const [pvFor, setPvFor] = useState<string | null>(null);

  const setFilters = (patch: Partial<ResultFilters>) => {
    const next = { ...filters, ...patch };
    for (const key of Object.keys(next) as (keyof ResultFilters)[]) if (!next[key]) delete next[key];
    const query = toResultSearchParams(next).toString();
    router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
  };

  const data = report.data;
  const rows = calls.data?.pages.flatMap((page) => page.data) ?? [];
  const unreached = data ? data.outcomes.no_answer + data.outcomes.busy + data.outcomes.voicemail : 0;
  const filtered = Object.keys(filters).length > 0;

  return (
    <section className="grid gap-4" aria-labelledby="results-title">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <h2 id="results-title" className="text-lg font-semibold tracking-tight">
          Résultats
        </h2>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="outline"
            disabled={book.isPending || rows.length === 0}
            onClick={() =>
              book.mutate(filters, {
                onSuccess: (count) => toast.success(`Recueil de ${count} PV généré.`),
                onError: (cause) => toast.error(errorText(cause, "Génération impossible.")),
              })
            }
          >
            {book.isPending ? <Spinner data-icon="inline-start" /> : <BookOpenIcon data-icon="inline-start" />}
            Recueil PDF
          </Button>
          {can(user, "campaigns.export") && <ExcelExport campaignId={campaignId} filters={filters} />}
        </div>
      </div>

      <div className="flex flex-wrap items-end gap-3 rounded-lg border bg-card p-3">
        <div className="grid gap-1">
          <Label htmlFor="results-from" className="text-xs text-muted-foreground">
            Du
          </Label>
          <Input
            id="results-from"
            type="date"
            className="h-8 w-40"
            value={filters.from ?? ""}
            onChange={(event) => setFilters({ from: event.target.value || undefined })}
          />
        </div>
        <div className="grid gap-1">
          <Label htmlFor="results-to" className="text-xs text-muted-foreground">
            Au
          </Label>
          <Input
            id="results-to"
            type="date"
            className="h-8 w-40"
            value={filters.to ?? ""}
            onChange={(event) => setFilters({ to: event.target.value || undefined })}
          />
        </div>
        <div className="grid gap-1">
          <Label htmlFor="results-agent" className="text-xs text-muted-foreground">
            Agent
          </Label>
          <Select
            value={filters.agent ?? ALL}
            onValueChange={(value) => setFilters({ agent: value === ALL ? undefined : value })}
          >
            <SelectTrigger id="results-agent" className="h-8 w-48">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Tous les agents</SelectItem>
              {data?.agents.map((agent) => (
                <SelectItem key={agent.id} value={agent.id}>
                  {agent.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="grid gap-1">
          <Label htmlFor="results-outcome" className="text-xs text-muted-foreground">
            Issue
          </Label>
          <Select
            value={filters.outcome ?? ALL}
            onValueChange={(value) => setFilters({ outcome: value === ALL ? undefined : (value as CallOutcome) })}
          >
            <SelectTrigger id="results-outcome" className="h-8 w-44">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Toutes les issues</SelectItem>
              {OUTCOMES.map((outcome) => (
                <SelectItem key={outcome.value} value={outcome.value}>
                  {outcome.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        {filtered && (
          <Button variant="ghost" size="sm" onClick={() => router.replace(pathname, { scroll: false })}>
            <XIcon data-icon="inline-start" />
            Réinitialiser
          </Button>
        )}
      </div>

      {report.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>Impossible de charger les résultats.</AlertDescription>
        </Alert>
      ) : (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4" aria-busy={!data}>
          {data ? (
            <>
              <StatTile label="Appels passés" value={data.calls} icon={PhoneCallIcon} />
              <StatTile
                label="Entretiens aboutis"
                value={data.outcomes.completed}
                icon={ThumbsUpIcon}
                hint={data.calls > 0 ? `${percent(data.outcomes.completed, data.calls)} des appels` : undefined}
              />
              <StatTile
                label="Refus"
                value={data.outcomes.refused}
                icon={ThumbsDownIcon}
                hint={data.calls > 0 ? `${percent(data.outcomes.refused, data.calls)} des appels` : undefined}
              />
              <StatTile
                label="Non joints"
                value={unreached}
                icon={PhoneOffIcon}
                hint="Pas de réponse, occupé, messagerie"
              />
            </>
          ) : (
            Array.from({ length: 4 }, (_, index) => <Skeleton key={index} className="h-24 rounded-xl" />)
          )}
        </div>
      )}

      {data && data.calls > 0 && (
        <div className="grid gap-4 lg:grid-cols-2">
          {data.questions
            .filter((question) => question.options.length > 0 || question.average !== null)
            .map((question) => (
              <Card key={question.key}>
                <CardHeader>
                  <CardTitle className="text-sm leading-snug font-medium">{question.label}</CardTitle>
                  <p className="text-xs text-muted-foreground">
                    {question.answered} réponse{question.answered > 1 ? "s" : ""}
                    {question.average !== null && ` · moyenne ${question.average.toLocaleString("fr-FR")}`}
                  </p>
                </CardHeader>
                {question.options.length > 0 && (
                  <CardContent>
                    <BarList
                      items={question.options.map((option) => ({
                        key: option.key,
                        label: option.label,
                        value: option.count,
                      }))}
                      empty="Aucune réponse."
                    />
                  </CardContent>
                )}
              </Card>
            ))}

          <Card className="lg:col-span-2">
            <CardHeader>
              <CardTitle className="text-base">Par agent</CardTitle>
            </CardHeader>
            <CardContent>
              <Table>
                <TableHeader>
                  <TableRow className="hover:bg-transparent">
                    <TableHead>Agent</TableHead>
                    <TableHead className="text-right">Appels</TableHead>
                    <TableHead className="text-right">Aboutis</TableHead>
                    <TableHead className="text-right">Taux</TableHead>
                    <TableHead className="text-right">Durée moyenne</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {data.agents.map((agent) => (
                    <TableRow key={agent.id}>
                      <TableCell className="font-medium">{agent.name}</TableCell>
                      <TableCell className="text-right tabular-nums">{agent.calls}</TableCell>
                      <TableCell className="text-right tabular-nums">{agent.completed}</TableCell>
                      <TableCell className="text-right tabular-nums">{percent(agent.completed, agent.calls)}</TableCell>
                      <TableCell className="text-right tabular-nums">
                        {formatDuration(agent.average_duration_seconds)}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </CardContent>
          </Card>
        </div>
      )}

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Appels passés</CardTitle>
        </CardHeader>
        <CardContent>
          {calls.isPending ? (
            <Skeleton className="h-40 w-full" />
          ) : rows.length === 0 ? (
            <p className="py-6 text-center text-sm text-muted-foreground">
              {filtered ? "Aucun appel ne correspond à ces filtres." : "Aucun appel passé pour l'instant."}
            </p>
          ) : (
            <div className="grid gap-3">
              <div className="overflow-x-auto">
                <Table>
                  <TableHeader>
                    <TableRow className="hover:bg-transparent">
                      <TableHead>Date</TableHead>
                      <TableHead>Agent</TableHead>
                      <TableHead>Contact</TableHead>
                      <TableHead>Issue</TableHead>
                      <TableHead className="text-right">Durée</TableHead>
                      <TableHead className="w-12">
                        <span className="sr-only">PV</span>
                      </TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {rows.map((call) => (
                      <TableRow key={call.id}>
                        <TableCell className="whitespace-nowrap">{dateTime.format(new Date(call.ended_at))}</TableCell>
                        <TableCell>{call.agent.name}</TableCell>
                        <TableCell>
                          <span className="grid leading-tight">
                            <span className="tabular-nums">{call.contact.phone_display}</span>
                            <span className="text-xs text-muted-foreground">
                              {call.customer?.name ?? call.contact.name ?? "Non identifié"}
                            </span>
                          </span>
                        </TableCell>
                        <TableCell>{call.outcome.label}</TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatDuration(call.duration_seconds)}
                        </TableCell>
                        <TableCell>
                          <Button
                            variant="ghost"
                            size="icon"
                            aria-label={`PV de l'appel au ${call.contact.phone_display}`}
                            disabled={callPv.isPending && pvFor === call.id}
                            onClick={() => {
                              setPvFor(call.id);
                              callPv.mutate(call.id, {
                                onError: (cause) => toast.error(errorText(cause, "Génération impossible.")),
                              });
                            }}
                          >
                            {callPv.isPending && pvFor === call.id ? <Spinner /> : <FileTextIcon />}
                          </Button>
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
              {calls.hasNextPage && (
                <Button
                  variant="outline"
                  className="w-fit justify-self-center"
                  disabled={calls.isFetchingNextPage}
                  onClick={() => void calls.fetchNextPage()}
                >
                  {calls.isFetchingNextPage && <Spinner data-icon="inline-start" />}
                  Charger plus
                </Button>
              )}
            </div>
          )}
        </CardContent>
      </Card>
    </section>
  );
}
