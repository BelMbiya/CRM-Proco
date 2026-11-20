"use client";

import { keepPreviousData, queryOptions } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";

import { type DashboardFilters, toDashboardQuery } from "./model";

export const dashboardQuery = (filters: DashboardFilters) =>
  queryOptions({
    queryKey: ["dashboard", filters] as const,
    queryFn: async () => (await unwrap(api.GET("/dashboard", { params: { query: toDashboardQuery(filters) } }))).data,
    placeholderData: keepPreviousData,
    // Agrégats mis en cache 60 s côté API : inutile de relire plus souvent.
    refetchInterval: 60_000,
  });

export type DashboardData = Awaited<ReturnType<NonNullable<ReturnType<typeof dashboardQuery>["queryFn"]>>>;
