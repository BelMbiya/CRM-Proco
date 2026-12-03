"use client";

import { queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";
import { clearAllDrafts } from "@/lib/drafts";
import { disconnectEcho } from "@/lib/realtime/echo";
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

/** Première connexion : remplacer le mot de passe temporaire par le sien. */
export function useSetInitialPassword() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (payload: { current_password: string; password: string; password_confirmation: string }) =>
      unwrap(api.POST("/auth/password/initial", { body: payload })),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: authKeys.me }),
  });
}

export function useLogout() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async () => unwrap(api.POST("/auth/logout")),
    onSettled: () => {
      // Quelle que soit la réponse, plus aucune donnée de l'utilisateur ne reste en mémoire,
      // et plus aucun événement temps réel n'arrive pour la session terminée.
      queryClient.clear();
      disconnectEcho();
      // 🛡️ Poste partagé : aucune saisie de l'agent ne survit à sa session.
      clearAllDrafts();
    },
  });
}

export function useStartTwoFactorEnrollment() {
  return useMutation({
    mutationFn: async () => (await unwrap(api.POST("/auth/two-factor"))).data,
  });
}

/** Nouveau jeu de codes de récupération : les précédents cessent immédiatement de fonctionner. */
export function useRegenerateRecoveryCodes() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (password: string) =>
      (await unwrap(api.POST("/auth/two-factor/recovery-codes", { body: { password } }))).data.recovery_codes.map(
        String,
      ),
    // Le nombre de codes restants affiché sur le profil repart au maximum.
    onSuccess: () => queryClient.invalidateQueries({ queryKey: authKeys.me }),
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
