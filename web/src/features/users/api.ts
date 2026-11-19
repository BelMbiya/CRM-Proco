"use client";

import {
  infiniteQueryOptions,
  keepPreviousData,
  queryOptions,
  useMutation,
  useQueryClient,
} from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

import { type UserFilters, toApiQuery } from "./filters";

/**
 * Accès « utilisateurs » (Repository front). Clés hiérarchiques : invalider `users.all`
 * rafraîchit listes et fiches ; une mutation sur un compte n'invalide que ce qu'elle touche.
 */
export const userKeys = {
  all: ["users"] as const,
  lists: () => [...userKeys.all, "list"] as const,
  list: (filters: UserFilters) => [...userKeys.lists(), filters] as const,
  detail: (id: string) => [...userKeys.all, "detail", id] as const,
  activity: (id: string) => [...userKeys.all, "activity", id] as const,
};

export const usersQuery = (filters: UserFilters) =>
  queryOptions({
    queryKey: userKeys.list(filters),
    queryFn: () => unwrap(api.GET("/users", { params: { query: toApiQuery(filters) } })),
    // Pas de « trou » visuel entre deux pages ou deux recherches : on garde l'ancien résultat affiché.
    placeholderData: keepPreviousData,
  });

export const userQuery = (id: string) =>
  queryOptions({
    queryKey: userKeys.detail(id),
    queryFn: async () => (await unwrap(api.GET("/users/{user}", { params: { path: { user: id } } }))).data,
  });

export const userActivityQuery = (id: string) =>
  infiniteQueryOptions({
    queryKey: userKeys.activity(id),
    queryFn: ({ pageParam }) =>
      unwrap(
        api.GET("/users/{user}/activity", {
          params: { path: { user: id }, query: { per_page: 20, ...(pageParam && { cursor: pageParam }) } },
        }),
      ),
    initialPageParam: null as string | null,
    getNextPageParam: (page) => page.meta.next_cursor ?? null,
  });

type InvitePayload = components["schemas"]["StoreUserRequest"];
type UpdatePayload = components["schemas"]["UpdateUserRequest"];

export function useInviteUser() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: InvitePayload) => (await unwrap(api.POST("/users", { body: payload }))).data,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: userKeys.lists() }),
  });
}

export function useUpdateUser(id: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: UpdatePayload) =>
      (await unwrap(api.PATCH("/users/{user}", { params: { path: { user: id } }, body: payload }))).data,
    onSuccess: (user) => {
      queryClient.setQueryData(userKeys.detail(id), user);
      void queryClient.invalidateQueries({ queryKey: userKeys.lists() });
      void queryClient.invalidateQueries({ queryKey: userKeys.activity(id) });
    },
  });
}

export function useSetUserActive(id: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (active: boolean) =>
      unwrap(
        active
          ? api.POST("/users/{user}/activate", { params: { path: { user: id } } })
          : api.POST("/users/{user}/deactivate", { params: { path: { user: id } } }),
      ),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: userKeys.all }),
  });
}

export function useResendInvitation(id: string) {
  return useMutation({
    mutationFn: () => unwrap(api.POST("/users/{user}/invitation", { params: { path: { user: id } } })),
  });
}

export function useRevokeUserSessions(id: string) {
  return useMutation({
    mutationFn: () => unwrap(api.POST("/users/{user}/sessions/revoke", { params: { path: { user: id } } })),
  });
}
