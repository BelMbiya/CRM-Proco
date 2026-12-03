"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useMemo } from "react";

import { type ActivityFilters, parseActivityFilters, toActivitySearchParams } from "./model";

/** Filtres d'activité lus et écrits dans l'URL (vue partageable, retour arrière cohérent). */
export function useActivityFilters(): [ActivityFilters, (patch: Partial<ActivityFilters>) => void] {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const filters = useMemo(() => parseActivityFilters(new URLSearchParams(searchParams.toString())), [searchParams]);

  const update = useCallback(
    (patch: Partial<ActivityFilters>) => {
      const query = toActivitySearchParams({ ...filters, ...patch }).toString();
      router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
    },
    [filters, pathname, router],
  );

  return [filters, update];
}

/** Lien vers une autre vue d'activité en conservant la période choisie. */
export function activityHref(path: string, filters: ActivityFilters, agent: string | null = null): string {
  // L'équipe ne sert qu'à la vue « par agent » ; l'agent, qu'au détail.
  const team = path === "/activite/agents" ? filters.team : null;
  const query = toActivitySearchParams({ ...filters, agent, team }).toString();
  return query ? `${path}?${query}` : path;
}
