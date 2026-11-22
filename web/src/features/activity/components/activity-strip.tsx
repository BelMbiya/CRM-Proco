"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowRightIcon, CircleCheckIcon, InboxIcon, LockIcon } from "lucide-react";
import Link from "next/link";

import { Skeleton } from "@/components/ui/skeleton";
import { meQuery } from "@/features/auth/api";

import { activityQuery } from "../api";
import { DEFAULT_ACTIVITY_FILTERS, hasOwnActivity } from "../model";

/**
 * Bandeau compact « mon activité du jour » en tête de l'écran de travail de l'agent.
 * Discret par conception : il informe sans détourner de la saisie. Une erreur le masque
 * (l'écran principal ne dépend pas de lui).
 */
export function ActivityStrip() {
  const { data: user } = useQuery(meQuery);
  const enabled = hasOwnActivity(user);
  const activity = useQuery({ ...activityQuery(DEFAULT_ACTIVITY_FILTERS), enabled });

  if (!enabled || activity.isError) return null;

  const totals = activity.data?.totals;
  const items = [
    { label: "résolu", plural: "résolus", value: totals?.resolved, icon: CircleCheckIcon },
    { label: "clos", plural: "clos", value: totals?.closed, icon: LockIcon },
    { label: "en cours", plural: "en cours", value: totals?.open_now, icon: InboxIcon },
  ];

  return (
    <Link
      href="/activite"
      aria-label="Mon activité du jour : voir le détail"
      className="group flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border bg-card px-4 py-2.5 text-sm transition-colors outline-none hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring"
    >
      <span className="font-medium">Aujourd&apos;hui</span>
      {items.map((item) => (
        <span key={item.label} className="flex items-center gap-1.5 text-muted-foreground">
          <item.icon className="size-3.5" aria-hidden />
          {item.value === undefined ? (
            <Skeleton className="h-4 w-14" />
          ) : (
            <>
              <span className="font-semibold text-foreground tabular-nums">{item.value}</span>
              {item.value > 1 ? item.plural : item.label}
            </>
          )}
        </span>
      ))}
      <span className="ml-auto flex items-center gap-1 text-muted-foreground group-hover:text-foreground">
        Mon activité
        <ArrowRightIcon className="size-3.5 transition-transform group-hover:translate-x-0.5" aria-hidden />
      </span>
    </Link>
  );
}
