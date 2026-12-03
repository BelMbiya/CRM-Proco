"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertCircleIcon,
  BookOpenIcon,
  PhoneCallIcon,
  PhoneOffIcon,
  ThumbsDownIcon,
  ThumbsUpIcon,
  XIcon,
} from "lucide-react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useMemo } from "react";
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
import { useCallsBook } from "@/features/pv/actions";
import { can } from "@/lib/auth/permissions";
import { pdfErrorMessage } from "@/lib/pdf/pdfmake";
import { formatDuration } from "@/lib/format/date";

import { type CallOutcome, type ResultFilters, campaignReportQuery } from "../api";
import { OUTCOMES } from "../call";
import { parseResultFilters, toResultSearchParams } from "../model";

import { CallHistory } from "./call-history";

const ALL = "all";
const percent = (part: number, total: number) => (total === 0 ? "—" : `${Math.round((part / total) * 100)} %`);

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
  const book = useCallsBook(campaignId);

  const setFilters = (patch: Partial<ResultFilters>) => {
    const next = { ...filters, ...patch };
    for (const key of Object.keys(next) as (keyof ResultFilters)[]) if (!next[key]) delete next[key];
    const query = toResultSearchParams(next).toString();
    router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
  };

  const data = report.data;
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
            disabled={book.isPending || !data || data.calls === 0}
            onClick={() =>
              book.mutate(filters, {
                onSuccess: (count) => toast.success(`Recueil de ${count} PV généré.`),
                onError: (cause) => toast.error(pdfErrorMessage(cause)),
              })
            }
          >
            {book.isPending ? <Spinner data-icon="inline-start" /> : <BookOpenIcon data-icon="inline-start" />}
            Recueil PDF
          </Button>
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

      <CallHistory
        campaignId={campaignId}
        filters={filters}
        title="Appels passés"
        showAgent
        exportable={can(user, "campaigns.export")}
        emptyText={filtered ? "Aucun appel ne correspond à ces filtres." : "Aucun appel passé pour l'instant."}
      />
    </section>
  );
}
