"use client";

import { queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

/** Compte de l'utilisateur connecté : mot de passe et sessions actives. */
export const accountKeys = { sessions: ["account", "sessions"] as const };

export const sessionsQuery = queryOptions({
  queryKey: accountKeys.sessions,
  queryFn: async () => (await unwrap(api.GET("/auth/sessions"))).data,
});

export function useChangePassword() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (payload: components["schemas"]["UpdatePasswordRequest"]) =>
      unwrap(api.PUT("/auth/password", { body: payload })),
    // Les autres sessions viennent d'être fermées par l'API.
    onSuccess: () => queryClient.invalidateQueries({ queryKey: accountKeys.sessions }),
  });
}

export function useRevokeSession() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: string) => unwrap(api.DELETE("/auth/sessions/{session}", { params: { path: { session: id } } })),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: accountKeys.sessions }),
  });
}

/** Mot de passe dans le CORPS de la requête (l'API refuse un mot de passe dans l'URL). */
export function useRevokeOtherSessions() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (password: string) => unwrap(api.POST("/auth/sessions/revoke-others", { body: { password } })),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: accountKeys.sessions }),
  });
}
