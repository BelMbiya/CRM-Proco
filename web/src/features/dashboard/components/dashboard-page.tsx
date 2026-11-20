"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, InboxIcon, SirenIcon, TimerIcon, UserXIcon } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useMemo } from "react";

import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Select, SelectContent, SelectItem, SelectSeparator, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { meQuery } from "@/features/auth/api";
import { teamsQuery, ticketCategoriesQuery } from "@/features/tickets/api";
import { PRIORITY_LABELS, STATUS_LABELS, TICKET_PRIORITIES, TICKET_STATUSES } from "@/features/tickets/model";
import { can } from "@/lib/auth/permissions";
import { formatDuration } from "@/lib/format/date";
import { cn } from "@/lib/utils";

import { dashboardQuery } from "../api";
import { type DashboardFilters, PERIODS, formatRate, parseDashboardFilters, toDashboardSearchParams } from "../model";

import { BarList } from "./bar-list";
import { DailyChart } from "./daily-chart";

const ALL = "all";

function useDashboardFilters(): [DashboardFilters, (patch: Partial<DashboardFilters>) => void] {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const filters = useMemo(() => parseDashboardFilters(new URLSearchParams(searchParams.toString())), [searchParams]);

  const update = useCallback(
    (patch: Partial<DashboardFilters>) => {
      const query = toDashboardSearchParams({ ...filters, ...patch }).toString();
      router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
    },
    [filters, pathname, router],
  );

  return [filters, update];
}

/** Indicateur clé (hero number) : un nombre, son libellé, éventuellement un lien vers le détail. */
function Tile({
  label,
  value,
  hint,
  icon: Icon,
  tone = "default",
  href,
}: {
  label: string;
  value: string | number;
  hint?: string;
  icon?: typeof InboxIcon;
  tone?: "default" | "danger";
  href?: string;
}) {
  const body = (
    <Card size="sm" className={cn("h-full transition-colors", href && "hover:bg-accent/50")}>
      <CardHeader>
        <CardDescription className="flex items-center gap-1.5">
          {Icon && <Icon className={cn("size-3.5", tone === "danger" && "text-destructive")} aria-hidden />}
          {label}
        </CardDescription>
        <CardTitle className={cn("text-3xl font-semibold tabular-nums", tone === "danger" && "text-destructive")}>
          {value}
        </CardTitle>
        {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
      </CardHeader>
    </Card>
  );

  return href ? (
    <Link href={href} className="rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-ring">
      {body}
    </Link>
  ) : (
    body
  );
}

/**
 * Tableau de bord superviseur (US-2.5) : file ouverte, activité, respect des délais, temps par
 * statut, charge par agent, plaintes par catégorie. Périmètre = ce que l'utilisateur peut voir.
 */
export function DashboardPage() {
  const { data: user } = useQuery(meQuery);
  const [filters, setFilters] = useDashboardFilters();
  const dashboard = useQuery(dashboardQuery(filters));
  const categories = useQuery(ticketCategoriesQuery);
  const teams = useQuery({ ...teamsQuery, enabled: can(user, "tickets.view-all") });

  const data = dashboard.data;

  return (
    <div className="mx-auto grid max-w-7xl gap-6">
      <PageHeader
        title="Tableau de bord"
        description={
          can(user, "tickets.view-all") ? "Toutes les équipes." : "Votre périmètre : votre équipe et vos tickets."
        }
        actions={
          <div className="flex flex-wrap gap-2">
            <div role="radiogroup" aria-label="Période" className="inline-flex rounded-md border p-0.5">
              {PERIODS.map((period) => (
                <button
                  key={period.id}
                  type="button"
                  role="radio"
                  aria-checked={filters.period === period.id}
                  onClick={() => setFilters({ period: period.id })}
                  className={cn(
                    "h-8 rounded-sm px-3 text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
                    filters.period === period.id
                      ? "bg-secondary font-medium"
                      : "text-muted-foreground hover:text-foreground",
                  )}
                >
                  {period.label}
                </button>
              ))}
            </div>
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
                  {teams.data?.map((team) => (
                    <SelectItem key={team.id} value={team.id}>
                      {team.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
            <Select
              value={filters.category ?? ALL}
              onValueChange={(value) => setFilters({ category: value === ALL ? null : value })}
            >
              <SelectTrigger className="w-48" aria-label="Catégorie">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={ALL}>Toutes les catégories</SelectItem>
                <SelectSeparator />
                {categories.data?.map((category) => (
                  <SelectItem key={category.id} value={category.id}>
                    {category.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        }
      />

      {dashboard.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{dashboard.error.message}</AlertDescription>
        </Alert>
      ) : !data ? (
        <div className="grid gap-4 md:grid-cols-4">
          {Array.from({ length: 8 }, (_, index) => (
            <Skeleton key={index} className="h-28" />
          ))}
        </div>
      ) : (
        <div className={cn("grid gap-6 transition-opacity", dashboard.isFetching && "opacity-70")}>
          <section aria-label="File ouverte" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Tile label="Tickets ouverts" value={data.open.total} icon={InboxIcon} href="/tickets" />
            <Tile label="Non assignés" value={data.open.unassigned} icon={UserXIcon} href="/tickets?assignee=none" />
            <Tile
              label="Hors délai"
              value={data.open.breached}
              icon={SirenIcon}
              tone={data.open.breached > 0 ? "danger" : "default"}
              hint="Échéance SLA dépassée"
            />
            <Tile
              label="Délai médian de résolution"
              value={
                data.sla.median_resolution_minutes === null
                  ? "—"
                  : formatDuration(data.sla.median_resolution_minutes * 60)
              }
              icon={TimerIcon}
              hint="Sur les tickets résolus de la période"
            />
          </section>

          <section aria-label="Activité de la période" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Tile label="Entrés sur la période" value={data.period.created} />
            <Tile label="Résolus sur la période" value={data.period.resolved} />
            <Tile
              label="Première réponse dans les délais"
              value={formatRate(data.sla.first_response_rate)}
              hint={
                data.sla.avg_first_response_minutes === null
                  ? undefined
                  : `Moyenne : ${formatDuration(data.sla.avg_first_response_minutes * 60)}`
              }
            />
            <Tile label="Résolution dans les délais" value={formatRate(data.sla.resolution_rate)} />
          </section>

          <Card>
            <CardHeader>
              <CardTitle>Activité quotidienne</CardTitle>
              <CardDescription>Tickets entrés et résolus chaque jour (jours de l&apos;entreprise).</CardDescription>
            </CardHeader>
            <CardContent>
              <DailyChart daily={data.daily} />
            </CardContent>
          </Card>

          <div className="grid gap-6 lg:grid-cols-2">
            <Card>
              <CardHeader>
                <CardTitle>File ouverte par statut</CardTitle>
              </CardHeader>
              <CardContent>
                <BarList
                  items={TICKET_STATUSES.filter((status) => (data.open.by_status[status] ?? 0) > 0).map((status) => ({
                    key: status,
                    label: STATUS_LABELS[status],
                    value: data.open.by_status[status] ?? 0,
                  }))}
                  empty="Aucun ticket ouvert."
                />
              </CardContent>
            </Card>
            <Card>
              <CardHeader>
                <CardTitle>File ouverte par priorité</CardTitle>
              </CardHeader>
              <CardContent>
                <BarList
                  items={[...TICKET_PRIORITIES].reverse().map((priority) => ({
                    key: priority,
                    label: PRIORITY_LABELS[priority],
                    value: data.open.by_priority[priority] ?? 0,
                  }))}
                />
              </CardContent>
            </Card>
            <Card>
              <CardHeader>
                <CardTitle>Temps moyen par statut</CardTitle>
                <CardDescription>D&apos;après le tracking des statuts de la période.</CardDescription>
              </CardHeader>
              <CardContent>
                <BarList
                  items={data.time_in_status.map((row) => ({
                    key: row.status,
                    label: row.label,
                    value: row.avg_minutes,
                  }))}
                  format={(minutes) => formatDuration(minutes * 60)}
                />
              </CardContent>
            </Card>
            <Card>
              <CardHeader>
                <CardTitle>Plaintes par catégorie</CardTitle>
                <CardDescription>Tickets entrés sur la période.</CardDescription>
              </CardHeader>
              <CardContent>
                <BarList items={data.categories.map((row) => ({ key: row.id, label: row.name, value: row.created }))} />
              </CardContent>
            </Card>
          </div>

          <Card>
            <CardHeader>
              <CardTitle>Charge par agent</CardTitle>
              <CardDescription>Tickets ouverts assignés, et résolus sur la période.</CardDescription>
            </CardHeader>
            <CardContent>
              {data.workload.length === 0 ? (
                <p className="py-6 text-center text-sm text-muted-foreground">Aucun ticket assigné.</p>
              ) : (
                <table className="w-full text-sm">
                  <thead className="text-left text-muted-foreground">
                    <tr>
                      <th className="pb-2 font-medium">Agent</th>
                      <th className="pb-2 text-right font-medium">Ouverts</th>
                      <th className="pb-2 text-right font-medium">Résolus</th>
                    </tr>
                  </thead>
                  <tbody className="tabular-nums">
                    {data.workload.map((row) => (
                      <tr key={row.id} className="border-t">
                        <td className="py-2">{row.name}</td>
                        <td className="py-2 text-right font-medium">{row.open}</td>
                        <td className="py-2 text-right">{row.resolved}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </CardContent>
          </Card>
        </div>
      )}
    </div>
  );
}
