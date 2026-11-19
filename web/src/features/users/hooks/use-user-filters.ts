"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useMemo } from "react";

import { type UserFilters, parseUserFilters, toSearchParams, withFilter } from "../filters";

/**
 * Filtres lus depuis l'URL et mis à jour dans l'URL (router.replace : pas d'entrée d'historique
 * à chaque frappe, pas de remontée en haut de page).
 */
export function useUserFilters(): [UserFilters, (patch: Partial<UserFilters>) => void] {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();

  const filters = useMemo(() => parseUserFilters(new URLSearchParams(searchParams.toString())), [searchParams]);

  const update = useCallback(
    (patch: Partial<UserFilters>) => {
      const query = toSearchParams(withFilter(filters, patch)).toString();
      router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
    },
    [filters, pathname, router],
  );

  return [filters, update];
}
