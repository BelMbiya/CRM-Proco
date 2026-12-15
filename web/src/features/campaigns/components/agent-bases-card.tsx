"use client";

import { useQuery } from "@tanstack/react-query";
import { SearchIcon, SplitIcon, TriangleAlertIcon, UserMinusIcon, UsersRoundIcon } from "lucide-react";
import { useDeferredValue, useMemo, useState } from "react";
import { toast } from "sonner";

import { ConfirmDialog } from "@/components/data/confirm-dialog";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { InputGroup, InputGroupAddon, InputGroupInput } from "@/components/ui/input-group";
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { isApiError } from "@/lib/api/errors";

import { agentBasesQuery, useReleaseBase } from "../api";
import { fold, progressPercent, releasable } from "../bases";
import { DistributeDialog } from "./distribute-dialog";

/** Avancement d'une base en SVG (attributs de présentation : compatible CSP stricte). */
function BaseProgress({ percent }: { percent: number }) {
  return (
    <svg
      viewBox="0 0 100 1"
      preserveAspectRatio="none"
      className="h-1.5 w-full overflow-hidden rounded-full"
      aria-hidden
    >
      <rect x={0} y={0} width={100} height={1} className="fill-muted" />
      <rect x={0} y={0} width={percent} height={1} className="fill-success" />
    </svg>
  );
}

/**
 * Bases d'appel par agent (US-B1, B2) : chaque agent n'appelle que les numéros de sa base.
 * Pilotage : non attribués, avancement par agent, répartition et retrait.
 */
export function AgentBasesCard({
  campaignId,
  editable,
  active,
}: {
  campaignId: string;
  /** Campagne ni terminée ni archivée : répartir et retirer sont permis. */
  editable: boolean;
  active: boolean;
}) {
  const bases = useQuery(agentBasesQuery(campaignId));
  const release = useReleaseBase(campaignId);
  const [distributing, setDistributing] = useState(false);
  const [query, setQuery] = useState("");
  const needle = fold(useDeferredValue(query).trim());

  const data = bases.data;
  const withBase = useMemo(() => data?.agents.filter((agent) => agent.total > 0) ?? [], [data]);
  // Recherche locale (aucune requête par frappe) : la liste reste lisible avec un millier d'agents.
  const shown = useMemo(
    () =>
      needle === ""
        ? withBase
        : withBase.filter((agent) => fold(agent.name).includes(needle) || fold(agent.username).includes(needle)),
    [withBase, needle],
  );
  const nobodyCanCall =
    active && data !== undefined && data.unassigned > 0 && withBase.every((a) => releasable(a) === 0);

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <UsersRoundIcon className="size-4 text-muted-foreground" aria-hidden />
          Bases des agents
        </CardTitle>
        <CardDescription>
          {data
            ? `${data.unassigned} numéro${data.unassigned > 1 ? "s" : ""} non attribué${data.unassigned > 1 ? "s" : ""} · ${withBase.length} agent${withBase.length > 1 ? "s" : ""} avec une base`
            : "Chargement…"}
        </CardDescription>
        {editable && (
          <CardAction>
            <Button size="sm" disabled={!data || data.unassigned === 0} onClick={() => setDistributing(true)}>
              <SplitIcon data-icon="inline-start" />
              Répartir
            </Button>
          </CardAction>
        )}
      </CardHeader>

      <CardContent className="grid gap-4">
        {nobodyCanCall && (
          <Alert>
            <TriangleAlertIcon />
            <AlertTitle>Personne ne peut appeler</AlertTitle>
            <AlertDescription>
              La campagne est active mais aucun numéro n&apos;est attribué. Répartissez les numéros entre les agents.
            </AlertDescription>
          </Alert>
        )}

        {bases.isPending ? (
          <Skeleton className="h-24 w-full" />
        ) : bases.isError ? (
          <p className="text-sm text-destructive">Bases indisponibles pour l&apos;instant.</p>
        ) : withBase.length === 0 ? (
          <p className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">
            Aucun agent n&apos;a encore de base sur cette campagne.
          </p>
        ) : (
          <div className="grid gap-2">
            {withBase.length > 8 && (
              <InputGroup className="max-w-xs">
                <InputGroupAddon>
                  <SearchIcon />
                </InputGroupAddon>
                <InputGroupInput
                  type="search"
                  placeholder="Rechercher un agent…"
                  aria-label="Rechercher dans les bases"
                  value={query}
                  onChange={(event) => setQuery(event.target.value)}
                />
              </InputGroup>
            )}
            <div className="max-h-[32rem] overflow-y-auto rounded-md">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Agent</TableHead>
                    <TableHead className="text-right">Base</TableHead>
                    <TableHead className="text-right">À appeler</TableHead>
                    <TableHead className="text-right">Rappels</TableHead>
                    <TableHead className="text-right">Terminés</TableHead>
                    <TableHead className="w-32">Avancement</TableHead>
                    {editable && <TableHead className="w-10" />}
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {shown.length === 0 && (
                    <TableRow>
                      <TableCell colSpan={editable ? 7 : 6} className="py-6 text-center text-muted-foreground">
                        Aucun agent ne correspond à « {query} ».
                      </TableCell>
                    </TableRow>
                  )}
                  {shown.map((agent) => {
                    const percent = progressPercent(agent);
                    const free = releasable(agent);
                    return (
                      <TableRow
                        key={agent.id}
                        className="[contain-intrinsic-size:auto_3.25rem] [content-visibility:auto]"
                      >
                        <TableCell>
                          <div className="font-medium">{agent.name}</div>
                          <div className="text-xs text-muted-foreground">
                            {agent.username}
                            {agent.team && ` · ${agent.team.name}`}
                            {!agent.eligible && " · plus éligible"}
                          </div>
                        </TableCell>
                        <TableCell className="text-right tabular-nums">{agent.total}</TableCell>
                        <TableCell className="text-right tabular-nums">{agent.remaining}</TableCell>
                        <TableCell className="text-right tabular-nums">{agent.callbacks}</TableCell>
                        <TableCell className="text-right tabular-nums">{agent.done}</TableCell>
                        <TableCell>
                          <div className="flex items-center gap-2">
                            <BaseProgress percent={percent} />
                            <span className="w-9 text-right text-xs tabular-nums">{percent} %</span>
                          </div>
                        </TableCell>
                        {editable && (
                          <TableCell>
                            <ConfirmDialog
                              trigger={
                                <Button
                                  variant="ghost"
                                  size="icon"
                                  disabled={free === 0}
                                  aria-label={`Retirer la base restante de ${agent.name}`}
                                >
                                  <UserMinusIcon />
                                </Button>
                              }
                              title={`Retirer la base de ${agent.name} ?`}
                              description={`${free} numéro${free > 1 ? "s" : ""} non terminé${free > 1 ? "s" : ""} (rappels compris) redevien${free > 1 ? "nent" : "t"} non attribué${free > 1 ? "s" : ""}. Les appels déjà passés restent à son nom.`}
                              confirmLabel="Retirer"
                              destructive
                              onConfirm={async () => {
                                try {
                                  const result = await release.mutateAsync(agent.id);
                                  toast.success(
                                    `${result.released} numéro${result.released > 1 ? "s" : ""} libéré${result.released > 1 ? "s" : ""}.`,
                                  );
                                } catch (cause) {
                                  toast.error(
                                    isApiError(cause) ? (cause.detail ?? cause.message) : "Retrait impossible.",
                                  );
                                }
                              }}
                            />
                          </TableCell>
                        )}
                      </TableRow>
                    );
                  })}
                </TableBody>
              </Table>
            </div>
          </div>
        )}
      </CardContent>

      {editable && data && (
        <DistributeDialog
          campaignId={campaignId}
          agents={data.agents}
          teams={data.teams}
          unassigned={data.unassigned}
          open={distributing}
          onOpenChange={setDistributing}
        />
      )}
    </Card>
  );
}
