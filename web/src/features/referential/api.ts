"use client";

import { queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { ticketKeys } from "@/features/tickets/api";
import { api, unwrap } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

/**
 * Administration du référentiel des tickets (catégories, équipes). Toute modification invalide
 * aussi les listes de référence utilisées par les écrans tickets (formulaires, filtres).
 */
export const referentialKeys = {
  categories: ["admin", "ticket-categories"] as const,
  teams: ["admin", "teams"] as const,
  users: ["admin", "assignable-users"] as const,
};

export const adminCategoriesQuery = queryOptions({
  queryKey: referentialKeys.categories,
  queryFn: async () => (await unwrap(api.GET("/admin/ticket-categories"))).data,
});

export const adminTeamsQuery = queryOptions({
  queryKey: referentialKeys.teams,
  queryFn: async () => (await unwrap(api.GET("/admin/teams"))).data,
});

/** Comptes actifs, candidats à l'appartenance à une équipe (100 au plus par écran). */
export const activeUsersQuery = queryOptions({
  queryKey: referentialKeys.users,
  queryFn: async () =>
    (
      await unwrap(
        api.GET("/users", { params: { query: { "filter[status]": "active", per_page: 100, sort: "name" } } }),
      )
    ).data,
  staleTime: 60_000,
});

function useInvalidateCategories() {
  const queryClient = useQueryClient();

  return () => {
    void queryClient.invalidateQueries({ queryKey: referentialKeys.categories });
    void queryClient.invalidateQueries({ queryKey: ticketKeys.categories });
  };
}

export function useCreateCategory() {
  const invalidate = useInvalidateCategories();

  return useMutation({
    mutationFn: async (payload: components["schemas"]["StoreCategoryRequest"]) =>
      (await unwrap(api.POST("/admin/ticket-categories", { body: payload }))).data,
    onSuccess: invalidate,
  });
}

export function useUpdateCategory() {
  const invalidate = useInvalidateCategories();

  return useMutation({
    mutationFn: async ({ id, ...payload }: { id: string } & components["schemas"]["UpdateCategoryRequest"]) =>
      (
        await unwrap(
          api.PATCH("/admin/ticket-categories/{category}", { params: { path: { category: id } }, body: payload }),
        )
      ).data,
    onSuccess: invalidate,
  });
}

export function useReorderCategories() {
  const invalidate = useInvalidateCategories();

  return useMutation({
    mutationFn: async (payload: { parent_id: string | null; ids: string[] }) =>
      (await unwrap(api.PUT("/admin/ticket-categories/order", { body: payload }))).data,
    onSettled: invalidate,
  });
}

export function useDeleteCategory() {
  const invalidate = useInvalidateCategories();

  return useMutation({
    mutationFn: (id: string) =>
      unwrap(api.DELETE("/admin/ticket-categories/{category}", { params: { path: { category: id } } })),
    onSuccess: invalidate,
  });
}

function useInvalidateTeams() {
  const queryClient = useQueryClient();

  return () => {
    void queryClient.invalidateQueries({ queryKey: referentialKeys.teams });
    void queryClient.invalidateQueries({ queryKey: ticketKeys.teams });
  };
}

export function useCreateTeam() {
  const invalidate = useInvalidateTeams();

  return useMutation({
    mutationFn: async (payload: { name: string; supervisor_id?: string | null }) =>
      (await unwrap(api.POST("/admin/teams", { body: payload }))).data,
    onSuccess: invalidate,
  });
}

export function useUpdateTeam() {
  const invalidate = useInvalidateTeams();

  return useMutation({
    mutationFn: async ({
      id,
      ...payload
    }: {
      id: string;
      name?: string;
      supervisor_id?: string | null;
      is_active?: boolean;
    }) => (await unwrap(api.PATCH("/admin/teams/{team}", { params: { path: { team: id } }, body: payload }))).data,
    onSuccess: invalidate,
  });
}

export function useSyncTeamMembers() {
  const invalidate = useInvalidateTeams();

  return useMutation({
    mutationFn: async ({ id, userIds }: { id: string; userIds: string[] }) =>
      (
        await unwrap(
          api.PUT("/admin/teams/{team}/members", { params: { path: { team: id } }, body: { user_ids: userIds } }),
        )
      ).data,
    onSuccess: invalidate,
  });
}

/**
 * Rattachements équipes ↔ catégories (US-3.1) : modifier l'un change l'affichage des deux écrans
 * et l'arbre proposé à la saisie des tickets.
 */
function useInvalidateLinks() {
  const queryClient = useQueryClient();

  return () => {
    void queryClient.invalidateQueries({ queryKey: referentialKeys.categories });
    void queryClient.invalidateQueries({ queryKey: referentialKeys.teams });
    void queryClient.invalidateQueries({ queryKey: ticketKeys.categories });
  };
}

export function useSyncCategoryTeams() {
  const invalidate = useInvalidateLinks();

  return useMutation({
    mutationFn: async ({ id, teamIds }: { id: string; teamIds: string[] }) =>
      (
        await unwrap(
          api.PUT("/admin/ticket-categories/{category}/teams", {
            params: { path: { category: id } },
            body: { team_ids: teamIds },
          }),
        )
      ).data,
    onSuccess: invalidate,
  });
}

export function useSyncTeamCategories() {
  const invalidate = useInvalidateLinks();

  return useMutation({
    mutationFn: async ({ id, categoryIds }: { id: string; categoryIds: string[] }) =>
      (
        await unwrap(
          api.PUT("/admin/teams/{team}/categories", {
            params: { path: { team: id } },
            body: { category_ids: categoryIds },
          }),
        )
      ).data,
    onSuccess: invalidate,
  });
}
