"use client";

import Link from "next/link";

import { cn } from "@/lib/utils";

import type { ActivityFilters } from "../model";
import { activityHref } from "../use-activity-filters";

/** Onglets « Mon activité » / « Par agent » (la période choisie suit d'un onglet à l'autre). */
export function ActivityTabs({
  current,
  filters,
  showMine,
}: {
  current: "mine" | "agents";
  filters: ActivityFilters;
  showMine: boolean;
}) {
  const tabs = [
    ...(showMine ? [{ id: "mine" as const, label: "Mon activité", href: activityHref("/activite", filters) }] : []),
    { id: "agents" as const, label: "Par agent", href: activityHref("/activite/agents", filters) },
  ];

  return (
    <nav aria-label="Vues d'activité" className="flex gap-1 border-b">
      {tabs.map((tab) => (
        <Link
          key={tab.id}
          href={tab.href}
          aria-current={current === tab.id ? "page" : undefined}
          className={cn(
            "-mb-px border-b-2 px-3 py-2 text-sm font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
            current === tab.id
              ? "border-primary text-foreground"
              : "border-transparent text-muted-foreground hover:text-foreground",
          )}
        >
          {tab.label}
        </Link>
      ))}
    </nav>
  );
}
