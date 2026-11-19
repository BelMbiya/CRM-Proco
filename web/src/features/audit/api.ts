"use client";

import { infiniteQueryOptions } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

import { type AuditFilters, toAuditApiQuery } from "./model";

export type AuditEntry = components["schemas"]["AuditLogResource"];

export const auditKeys = {
  all: ["audit"] as const,
  list: (filters: AuditFilters) => [...auditKeys.all, "list", filters] as const,
};

/** Journal paginé par curseur : coût constant même sur des millions d'entrées. */
export const auditLogsQuery = (filters: AuditFilters) =>
  infiniteQueryOptions({
    queryKey: auditKeys.list(filters),
    queryFn: ({ pageParam }) =>
      unwrap(
        api.GET("/audit-logs", {
          params: { query: { ...toAuditApiQuery(filters), ...(pageParam && { cursor: pageParam }) } },
        }),
      ),
    initialPageParam: null as string | null,
    getNextPageParam: (page) => page.meta.next_cursor ?? null,
  });
