"use client";

import { queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { authKeys } from "@/features/auth/api";
import { api, unwrap } from "@/lib/api/client";

import type { Permission } from "./model";

export const roleKeys = { roles: ["roles"] as const, permissions: ["permissions"] as const };

export const rolesQuery = queryOptions({
  queryKey: roleKeys.roles,
  queryFn: async () => (await unwrap(api.GET("/roles"))).data,
});

/** Catalogue des permissions groupées par module (statique côté API : mis en cache longtemps). */
export const permissionCatalogQuery = queryOptions({
  queryKey: roleKeys.permissions,
  queryFn: async () => (await unwrap(api.GET("/permissions"))).data,
  staleTime: 30 * 60_000,
});

export function useUpdateRolePermissions() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ role, permissions }: { role: string; permissions: Permission[] }) =>
      unwrap(api.PUT("/roles/{role}/permissions", { params: { path: { role } }, body: { permissions } })),
    onSettled: () => {
      void queryClient.invalidateQueries({ queryKey: roleKeys.roles });
      // Ses propres droits ont pu changer : le menu et les boutons se recalculent.
      void queryClient.invalidateQueries({ queryKey: authKeys.me });
    },
  });
}
