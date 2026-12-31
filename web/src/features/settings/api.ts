"use client";

import { queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

import { refreshBranding } from "./actions";

export const settingsKeys = { all: ["settings"] as const };

export const settingsQuery = queryOptions({
  queryKey: settingsKeys.all,
  queryFn: async () => (await unwrap(api.GET("/settings"))).data,
});

/** Après chaque modification : cache client à jour, puis marque du rendu serveur invalidée. */
function useAfterChange() {
  const queryClient = useQueryClient();

  return async () => {
    await queryClient.invalidateQueries({ queryKey: settingsKeys.all });
    await refreshBranding();
  };
}

export type CompanySettings = Awaited<ReturnType<NonNullable<typeof settingsQuery.queryFn>>>;
export type SettingsPatch = Partial<Omit<CompanySettings, "logo_url">>;

export function useUpdateSettings() {
  const after = useAfterChange();

  return useMutation({
    // La requête générée type les paramètres structurés (horaires, cibles SLA) comme de simples
    // listes (règle « array ») : on s'appuie sur la forme exacte de la RÉPONSE, identique.
    mutationFn: async (payload: SettingsPatch) =>
      (
        await unwrap(
          api.PATCH("/settings", { body: payload as unknown as components["schemas"]["UpdateSettingsRequest"] }),
        )
      ).data,
    onSuccess: after,
  });
}

/** Logo du thème clair, du thème sombre (texte clair), ou icône de l'onglet (favicon). */
export type LogoVariant = "light" | "dark" | "icon";

export function useUploadLogo() {
  const after = useAfterChange();

  return useMutation({
    mutationFn: ({ file, variant }: { file: File; variant: LogoVariant }) => {
      const form = new FormData();
      form.append("logo", file);
      form.append("variant", variant);

      return unwrap(
        api.POST("/settings/logo", {
          body: form as unknown as components["schemas"]["UploadLogoRequest"],
          bodySerializer: (body) => body as unknown as FormData,
        }),
      );
    },
    onSuccess: after,
  });
}

export function useRemoveLogo() {
  const after = useAfterChange();

  return useMutation({
    mutationFn: (variant: LogoVariant) => unwrap(api.DELETE("/settings/logo", { params: { query: { variant } } })),
    onSuccess: after,
  });
}
