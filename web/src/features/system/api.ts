"use client";

import { keepPreviousData, queryOptions } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";

import type { SystemRange } from "./model";

export const systemHealthQuery = (range: SystemRange) =>
  queryOptions({
    queryKey: ["system", "health", range] as const,
    queryFn: async () => (await unwrap(api.GET("/system/health", { params: { query: { range } } }))).data,
    placeholderData: keepPreviousData,
    // Contrôles mis en cache 15 s et courbes 60 s côté API : 30 s suffit à suivre un incident.
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  });
