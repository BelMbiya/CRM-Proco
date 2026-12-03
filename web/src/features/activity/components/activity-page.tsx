"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertCircleIcon,
  ArrowLeftIcon,
  CircleCheckIcon,
  ClockIcon,
  InboxIcon,
  LockIcon,
  MessageSquareIcon,
  TicketPlusIcon,
  TimerIcon,
} from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect } from "react";

import { DailyBarsChart } from "@/components/charts/daily-bars-chart";
import { StatTile } from "@/components/data/stat-tile";
import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { meQuery } from "@/features/auth/api";
import { isApiError } from "@/lib/api/errors";
import { formatDuration } from "@/lib/format/date";

import { activityQuery } from "../api";
import { ACTIVITY_PERIODS, canViewTeamActivity, hasOwnActivity } from "../model";
import { activityHref, useActivityFilters } from "../use-activity-filters";

import { ActivityTabs } from "./activity-tabs";
import { CampaignCallsSection } from "./campaign-calls-section";
import { PeriodPicker } from "./period-picker";

const dayFormat = new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "long" });

function periodLabel(from: string, to: string): string {
  const format = (day: string) => dayFormat.format(new Date(`${day}T12:00:00`));
  return from === to ? `le ${format(from)}` : `du ${format(from)} au ${format(to)}`;
}

/**
 * Activité d'un agent (US-2.8) : la mienne par défaut, ou celle d'un agent de mon périmètre
 * (`?agent=`). Résolus / clos attribués à l'auteur de l'action.
 */
export function ActivityPage() {
  const router = useRouter();
  const { data: user } = useQuery(meQuery);
  const [filters, setFilters] = useActivityFilters();
  const activity = useQuery({ ...activityQuery(filters), enabled: Boolean(user) });

  const team = canViewTeamActivity(user);
  const own = hasOwnActivity(user);
  const viewingOther = filters.agent !== null;

  // Qualité : pas d'activité propre → la vue utile est « par agent ».
  useEffect(() => {
    if (user && !own && !viewingOther && team) router.replace(activityHref("/activite/agents", filters));
  }, [user, own, viewingOther, team, router, filters]);

  const data = activity.data;
  const notFound = isApiError(activity.error) && activity.error.status === 404;
  const multiDay = data ? data.period.from !== data.period.to : filters.period !== "jour" && filters.period !== "hier";
  const label = ACTIVITY_PERIODS.find((period) => period.id === filters.period)?.label ?? "";

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      {viewingOther && (
        <Button asChild variant="ghost" size="sm" className="-ml-2 w-fit text-muted-foreground">
          <Link href={activityHref("/activite/agents", filters)}>
            <ArrowLeftIcon data-icon="inline-start" />
            Par agent
          </Link>
        </Button>
      )}

      <PageHeader
        title={viewingOther ? (data ? `Activité de ${data.agent.name}` : "Activité") : "Mon activité"}
        description={
          data ? `Tickets traités ${periodLabel(data.period.from, data.period.to)}.` : `${label} — tickets traités.`
        }
        actions={
          <PeriodPicker
            key={`${filters.period}-${filters.from}-${filters.to}`}
            filters={filters}
            onChange={setFilters}
          />
        }
      />

      {team && !viewingOther && <ActivityTabs current="mine" filters={filters} showMine={own} />}

      {notFound ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>Cet agent n&apos;existe pas ou ne fait pas partie de votre périmètre.</AlertDescription>
        </Alert>
      ) : activity.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>
            Impossible de charger l&apos;activité.{" "}
            <button type="button" className="underline underline-offset-2" onClick={() => void activity.refetch()}>
              Réessayer
            </button>
          </AlertDescription>
        </Alert>
      ) : (
        <>
          <section aria-label="Compteurs" className="grid grid-cols-2 gap-3 md:grid-cols-4" aria-busy={!data}>
            {data ? (
              <>
                <StatTile
                  label="Résolus"
                  value={data.totals.resolved}
                  icon={CircleCheckIcon}
                  hint="Tickets passés à « Résolu »"
                />
                <StatTile label="Clos" value={data.totals.closed} icon={LockIcon} hint="Tickets clôturés" />
                <StatTile label="Créés" value={data.totals.created} icon={TicketPlusIcon} hint="Plaintes saisies" />
                <StatTile
                  label="Échanges client"
                  value={data.totals.replies}
                  icon={MessageSquareIcon}
                  hint="Hors notes internes"
                />
                <StatTile
                  label="En cours maintenant"
                  value={data.totals.open_now}
                  icon={InboxIcon}
                  hint="Tickets ouverts assignés"
                  href={viewingOther ? undefined : "/tickets?assignee=me"}
                />
                <StatTile
                  label="Délai médian de résolution"
                  value={
                    data.resolution.median_minutes === null ? "—" : formatDuration(data.resolution.median_minutes * 60)
                  }
                  icon={TimerIcon}
                  hint="De la création à la résolution"
                />
                <StatTile
                  label="Résolus dans les délais"
                  value={data.resolution.sla_rate === null ? "—" : `${data.resolution.sla_rate} %`}
                  icon={ClockIcon}
                  tone={data.resolution.sla_rate !== null && data.resolution.sla_rate < 80 ? "danger" : "default"}
                  hint="Selon le délai de résolution (SLA)"
                />
              </>
            ) : (
              Array.from({ length: 7 }, (_, index) => <Skeleton key={index} className="h-28 rounded-xl" />)
            )}
          </section>

          {data && <CampaignCallsSection filters={filters} />}

          {multiDay && (
            <Card>
              <CardHeader>
                <CardTitle className="text-base">Jour par jour</CardTitle>
              </CardHeader>
              <CardContent>
                {data ? (
                  <DailyBarsChart
                    daily={data.daily}
                    label="Tickets résolus et clos par jour"
                    series={[
                      { key: "resolved", label: "Résolus", unit: ["résolu", "résolus"] },
                      { key: "closed", label: "Clos", unit: ["clos", "clos"] },
                    ]}
                  />
                ) : (
                  <Skeleton className="h-52 w-full" />
                )}
              </CardContent>
            </Card>
          )}

          {data && data.totals.resolved + data.totals.closed + data.totals.created + data.totals.replies === 0 && (
            <p className="text-sm text-muted-foreground">Aucun ticket traité sur cette période.</p>
          )}
        </>
      )}
    </div>
  );
}
