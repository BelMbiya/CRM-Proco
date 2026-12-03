"use client";

import { useQuery } from "@tanstack/react-query";
import { PhoneCallIcon, PhoneIncomingIcon, ThumbsUpIcon, TimerIcon } from "lucide-react";
import Link from "next/link";

import { StatTile } from "@/components/data/stat-tile";
import { meQuery } from "@/features/auth/api";
import { campaignStatsQuery } from "@/features/campaigns/api";
import { type StatsFilters, formatRate, toStatsSearchParams } from "@/features/campaigns/stats";
import { can } from "@/lib/auth/permissions";
import { formatDuration } from "@/lib/format/date";

import type { ActivityFilters } from "../model";

/**
 * Appels de campagne de l'agent consulté, sur la même période que son activité. Absente sans appel,
 * ou sans droit de voir les appels d'un autre agent.
 */
export function CampaignCallsSection({ filters }: { filters: ActivityFilters }) {
  const { data: user } = useQuery(meQuery);
  const manages = can(user, "campaigns.manage");
  const allowed = filters.agent ? manages : can(user, "campaigns.view");
  // Sans agent choisi, c'est « moi » : à préciser pour un compte de pilotage, qui verrait tout le monde.
  const scoped: StatsFilters = { ...filters, agent: filters.agent ?? user?.id ?? null, team: null, campaign: null };
  const stats = useQuery({ ...campaignStatsQuery(scoped), enabled: allowed && scoped.agent !== null });

  if (!stats.data || stats.data.totals.calls === 0) return null;
  const { totals } = stats.data;
  const query = toStatsSearchParams(scoped).toString();

  return (
    <section aria-labelledby="campaign-calls" className="grid gap-3">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="campaign-calls" className="text-base font-semibold">
          Appels de campagne
        </h2>
        <Link
          href={query ? `/campagnes/statistiques?${query}` : "/campagnes/statistiques"}
          className="text-sm text-muted-foreground underline-offset-2 hover:underline"
        >
          Voir le détail
        </Link>
      </div>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        <StatTile
          label="Appels"
          value={totals.calls}
          icon={PhoneCallIcon}
          hint={`${totals.campaigns} campagne${totals.campaigns > 1 ? "s" : ""}`}
        />
        <StatTile
          label="Joints"
          value={totals.reached}
          icon={PhoneIncomingIcon}
          hint={`${formatRate(totals.reached, totals.calls)} des appels`}
        />
        <StatTile
          label="Aboutis"
          value={totals.completed}
          icon={ThumbsUpIcon}
          hint={`${formatRate(totals.completed, totals.calls)} des appels`}
        />
        <StatTile
          label="Durée moyenne"
          value={formatDuration(totals.average_duration_seconds)}
          icon={TimerIcon}
          hint={`${formatDuration(totals.talk_seconds)} au total`}
        />
      </div>
    </section>
  );
}
