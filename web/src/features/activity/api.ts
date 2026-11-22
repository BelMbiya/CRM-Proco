"use client";

import { keepPreviousData, queryOptions } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";

import { type ActivityFilters, toActivityQuery } from "./model";

/**
 * Clé racine : toute action qui change un compteur (création, prise en charge, transition)
 * l'invalide — voir `applyTicket` et le pont temps réel.
 */
export const activityKeys = {
  all: ["activity"] as const,
  agent: (filters: ActivityFilters) => [...activityKeys.all, "agent", filters] as const,
  agents: (filters: ActivityFilters) => [...activityKeys.all, "agents", filters] as const,
};

export const activityQuery = (filters: ActivityFilters) =>
  queryOptions({
    queryKey: activityKeys.agent(filters),
    queryFn: async () => (await unwrap(api.GET("/activity", { params: { query: toActivityQuery(filters) } }))).data,
    placeholderData: keepPreviousData,
    // Filet de sécurité sans temps réel : les compteurs du jour restent frais.
    refetchInterval: 60_000,
  });

export const agentsActivityQuery = (filters: ActivityFilters) =>
  queryOptions({
    queryKey: activityKeys.agents(filters),
    queryFn: async () => {
      const period = toActivityQuery({ ...filters, agent: null });
      return unwrap(
        api.GET("/activity/agents", { params: { query: { ...period, ...(filters.team && { team: filters.team }) } } }),
      );
    },
    placeholderData: keepPreviousData,
    refetchInterval: 60_000,
  });
