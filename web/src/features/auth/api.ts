"use client";

import { queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";
import { refreshCsrfCookie } from "@/lib/api/csrf";

/**
 * Accès « authentification » (Repository front) : clés de cache centralisées
 * pour une invalidation précise, et seule porte d'entrée vers les routes /auth.
 */
export const authKeys = {
  me: ["auth", "me"] as const,
};

export const meQuery = queryOptions({
  queryKey: authKeys.me,
  queryFn: async () => (await unwrap(api.GET("/auth/me"))).data,
  staleTime: 60_000,
  retry: false,
});

export type LoginResult = { twoFactorRequired: boolean };

export function useLogin() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (credentials: { login: string; password: string }): Promise<LoginResult> => {
      // Nouveau jeton CSRF à chaque tentative : la session est régénérée à la connexion.
      await refreshCsrfCookie();
      const body = await unwrap(api.POST("/auth/login", { body: credentials }));

      return { twoFactorRequired: body?.two_factor_required === true };
    },
    onSuccess: async (result) => {
      if (!result.twoFactorRequired) {
        await queryClient.invalidateQueries({ queryKey: authKeys.me });
      }
    },
  });
}

export function useTwoFactorChallenge() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: { code: string } | { recovery_code: string }) =>
      unwrap(api.POST("/auth/two-factor/challenge", { body: payload })),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: authKeys.me }),
  });
}

export function useLogout() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async () => unwrap(api.POST("/auth/logout")),
    onSettled: () => {
      // Quelle que soit la réponse, plus aucune donnée de l'utilisateur ne reste en mémoire.
      queryClient.clear();
    },
  });
}

export function useStartTwoFactorEnrollment() {
  return useMutation({
    mutationFn: async () => (await unwrap(api.POST("/auth/two-factor"))).data,
  });
}

export function useConfirmTwoFactorEnrollment() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (code: string) =>
      // Normalisés en chaînes : le contrat OpenAPI ne précise pas encore le type des éléments.
      (await unwrap(api.POST("/auth/two-factor/confirm", { body: { code } }))).data.recovery_codes.map(String),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: authKeys.me }),
  });
}
