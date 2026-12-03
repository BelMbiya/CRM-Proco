"use client";

import { queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";

/** Vues sauvegardées de la file (US-2.6) : une requête de filtres nommée. */
export const savedViewsQuery = queryOptions({
  queryKey: ["saved-views"] as const,
  queryFn: async () => (await unwrap(api.GET("/saved-views"))).data,
  staleTime: 60_000,
});

export type SavedView = Awaited<ReturnType<NonNullable<typeof savedViewsQuery.queryFn>>>[number];

export function useCreateSavedView() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: { name: string; query: string; shared: boolean }) =>
      (await unwrap(api.POST("/saved-views", { body: payload }))).data,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: savedViewsQuery.queryKey }),
  });
}

export function useDeleteSavedView() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: string) => unwrap(api.DELETE("/saved-views/{view}", { params: { path: { view: id } } })),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: savedViewsQuery.queryKey }),
  });
}

/** Lien vers la file avec les filtres de la vue (la requête est déjà en liste blanche côté API). */
export function savedViewHref(view: Pick<SavedView, "query">): string {
  return view.query ? `/tickets?${view.query}` : "/tickets";
}
