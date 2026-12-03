"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, ArrowDownIcon, ArrowUpIcon, ChevronRightIcon, UsersRoundIcon } from "lucide-react";
import Link from "next/link";
import { useMemo, useState } from "react";

import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { meQuery } from "@/features/auth/api";
import { teamsQuery } from "@/features/tickets/api";
import { isApiError } from "@/lib/api/errors";
import { can } from "@/lib/auth/permissions";
import { initials } from "@/lib/format/initials";
import { cn } from "@/lib/utils";

import { agentsActivityQuery } from "../api";
import { type AgentActivityRow, type AgentSortKey, canViewTeamActivity, hasOwnActivity, sortAgents } from "../model";
import { activityHref, useActivityFilters } from "../use-activity-filters";

import { ActivityTabs } from "./activity-tabs";
import { PeriodPicker } from "./period-picker";

const ALL = "all";

const COLUMNS: { key: Exclude<AgentSortKey, "name">; label: string; hint: string }[] = [
  { key: "resolved", label: "Résolus", hint: "Tickets passés à « Résolu » par l'agent" },
  { key: "closed", label: "Clos", hint: "Tickets clôturés par l'agent" },
  { key: "created", label: "Créés", hint: "Plaintes saisies" },
  { key: "replies", label: "Échanges", hint: "Échanges client consignés, hors notes internes" },
  { key: "open_now", label: "En cours", hint: "Tickets ouverts assignés, maintenant" },
];

/**
 * Activité par agent (US-2.8) : superviseur → ses équipes ; qualité et administrateurs → tous.
 * Tri au clic sur l'en-tête (aria-sort), ligne → détail de l'agent avec la même période.
 */
export function AgentsActivityPage() {
  const { data: user } = useQuery(meQuery);
  const [filters, setFilters] = useActivityFilters();
  const [sort, setSort] = useState<{ key: AgentSortKey; direction: "asc" | "desc" }>({
    key: "resolved",
    direction: "desc",
  });

  const allowed = canViewTeamActivity(user);
  const agents = useQuery({ ...agentsActivityQuery({ ...filters, agent: null }), enabled: allowed });
  const teams = useQuery({ ...teamsQuery, enabled: allowed });

  const rows = useMemo(() => sortAgents(agents.data?.data ?? [], sort.key, sort.direction), [agents.data, sort]);
  const totals = useMemo(
    () =>
      COLUMNS.reduce<Record<string, number>>((sum, column) => {
        sum[column.key] = rows.reduce((total, row) => total + row[column.key], 0);
        return sum;
      }, {}),
    [rows],
  );

  const toggleSort = (key: AgentSortKey) =>
    setSort((current) =>
      current.key === key
        ? { key, direction: current.direction === "desc" ? "asc" : "desc" }
        : { key, direction: key === "name" ? "asc" : "desc" },
    );

  const header = (key: AgentSortKey, label: string, className?: string, hint?: string) => {
    const active = sort.key === key;
    const Icon = sort.direction === "asc" ? ArrowUpIcon : ArrowDownIcon;

    return (
      <TableHead
        className={className}
        aria-sort={active ? (sort.direction === "asc" ? "ascending" : "descending") : "none"}
      >
        <button
          type="button"
          title={hint}
          onClick={() => toggleSort(key)}
          className={cn(
            "inline-flex items-center gap-1 rounded-sm outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring",
            active && "text-foreground",
          )}
        >
          {label}
          <Icon className={cn("size-3.5", !active && "invisible")} aria-hidden />
        </button>
      </TableHead>
    );
  };

  if (user && !allowed) {
    return (
      <Alert className="mx-auto max-w-xl">
        <AlertCircleIcon />
        <AlertDescription>
          L&apos;activité par agent est réservée aux superviseurs, à la qualité et aux administrateurs.
        </AlertDescription>
      </Alert>
    );
  }

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      <PageHeader
        title="Activité par agent"
        description={can(user, "tickets.view-all") ? "Tous les agents." : "Les agents de vos équipes."}
        actions={
          <>
            <PeriodPicker
              key={`${filters.period}-${filters.from}-${filters.to}`}
              filters={filters}
              onChange={setFilters}
            />
            {(teams.data?.length ?? 0) > 1 && (
              <Select
                value={filters.team ?? ALL}
                onValueChange={(value) => setFilters({ team: value === ALL ? null : value })}
              >
                <SelectTrigger className="w-44" aria-label="Équipe">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={ALL}>Toutes les équipes</SelectItem>
                  {teams.data?.map((item) => (
                    <SelectItem key={item.id} value={item.id}>
                      {item.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
          </>
        }
      />

      <ActivityTabs current="agents" filters={filters} showMine={hasOwnActivity(user)} />

      {agents.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>
            {isApiError(agents.error) && agents.error.status === 403
              ? "Accès refusé."
              : "Impossible de charger l'activité des agents."}{" "}
            <button type="button" className="underline underline-offset-2" onClick={() => void agents.refetch()}>
              Réessayer
            </button>
          </AlertDescription>
        </Alert>
      ) : agents.data && rows.length === 0 ? (
        <Empty className="border bg-card">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <UsersRoundIcon />
            </EmptyMedia>
            <EmptyTitle>Aucun agent</EmptyTitle>
            <EmptyDescription>Aucun agent actif dans votre périmètre.</EmptyDescription>
          </EmptyHeader>
        </Empty>
      ) : (
        <div className="overflow-x-auto rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                {header("name", "Agent", "min-w-56")}
                {COLUMNS.map((column) =>
                  header(column.key, column.label, "text-right [&>button]:ml-auto", column.hint),
                )}
                <TableHead className="w-8">
                  <span className="sr-only">Détail</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody aria-busy={!agents.data}>
              {!agents.data
                ? Array.from({ length: 6 }, (_, index) => (
                    <TableRow key={index}>
                      <TableCell colSpan={COLUMNS.length + 2}>
                        <Skeleton className="h-8 w-full" />
                      </TableCell>
                    </TableRow>
                  ))
                : rows.map((row) => (
                    <AgentRow
                      key={row.id}
                      row={row}
                      href={activityHref("/activite", { ...filters, team: null }, row.id)}
                    />
                  ))}
            </TableBody>
            {agents.data && rows.length > 1 && (
              <TableFooter>
                <TableRow className="hover:bg-transparent">
                  <TableCell className="font-medium">Total ({rows.length} agents)</TableCell>
                  {COLUMNS.map((column) => (
                    <TableCell key={column.key} className="text-right font-medium tabular-nums">
                      {totals[column.key]}
                    </TableCell>
                  ))}
                  <TableCell />
                </TableRow>
              </TableFooter>
            )}
          </Table>
        </div>
      )}
    </div>
  );
}

function AgentRow({ row, href }: { row: AgentActivityRow; href: string }) {
  return (
    <TableRow className="group relative">
      <TableCell>
        {/* Lien étiré : toute la ligne ouvre le détail de l'agent. */}
        <Link
          href={href}
          className="flex items-center gap-2.5 outline-none after:absolute after:inset-0 focus-visible:after:rounded-md focus-visible:after:ring-2 focus-visible:after:ring-ring"
        >
          <Avatar className="size-7">
            <AvatarFallback className="text-[11px]">{initials(row.name)}</AvatarFallback>
          </Avatar>
          <span className="grid">
            <span className="font-medium group-hover:underline">{row.name}</span>
            {row.team && <span className="text-xs text-muted-foreground">{row.team.name}</span>}
          </span>
        </Link>
      </TableCell>
      {COLUMNS.map((column) => (
        <TableCell
          key={column.key}
          className={cn("text-right tabular-nums", row[column.key] === 0 && "text-muted-foreground")}
        >
          {row[column.key]}
        </TableCell>
      ))}
      <TableCell>
        <ChevronRightIcon className="size-4 text-muted-foreground" aria-hidden />
      </TableCell>
    </TableRow>
  );
}
