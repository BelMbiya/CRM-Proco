"use client";

import { infiniteQueryOptions, queryOptions, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useMemo } from "react";

import { authKeys } from "@/features/auth/api";
import { api, unwrap } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";
import { REALTIME } from "@/lib/env";

export type AppNotification = components["schemas"]["NotificationResource"];

export const notificationKeys = {
  all: ["notifications"] as const,
  list: () => [...notificationKeys.all, "list"] as const,
  unread: () => [...notificationKeys.all, "unread-count"] as const,
};

export type UnreadSummary = { count: number; tickets: string[] };

/**
 * Non lus : nombre de notifications (cloche) + tickets concernés (pastille « Tickets »).
 * Poussé en temps réel si disponible, sinon relu chaque minute.
 */
export const unreadCountQuery = queryOptions({
  queryKey: notificationKeys.unread(),
  queryFn: async (): Promise<UnreadSummary> => {
    const { data } = await unwrap(api.GET("/notifications/unread-count"));
    return { count: data.count, tickets: data.tickets.map(String) };
  },
  refetchInterval: REALTIME ? 5 * 60_000 : 60_000,
});

export const notificationsQuery = infiniteQueryOptions({
  queryKey: notificationKeys.list(),
  queryFn: ({ pageParam }) =>
    unwrap(api.GET("/notifications", { params: { query: { per_page: 15, ...(pageParam && { cursor: pageParam }) } } })),
  initialPageParam: null as string | null,
  getNextPageParam: (page) => page.meta.next_cursor ?? null,
});

/** Tickets qui ont du nouveau pour moi (assignation, réponse, note interne…) : appartenance O(1). */
export function useUnreadTickets(): ReadonlySet<string> {
  const { data } = useQuery({ ...unreadCountQuery, select: (summary) => summary.tickets });
  return useMemo(() => new Set(data ?? []), [data]);
}

/**
 * Ticket ouvert = vu : retiré tout de suite de la pastille (mise à jour optimiste ciblée),
 * puis resynchronisé avec le serveur.
 */
export function useMarkTicketSeen() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (ticketId: string) =>
      unwrap(api.POST("/tickets/{ticket}/seen", { params: { path: { ticket: ticketId } } })),
    onMutate: async (ticketId) => {
      await queryClient.cancelQueries({ queryKey: notificationKeys.unread() });
      queryClient.setQueryData<UnreadSummary>(notificationKeys.unread(), (summary) =>
        summary ? { ...summary, tickets: summary.tickets.filter((id) => id !== ticketId) } : summary,
      );
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: notificationKeys.all }),
  });
}

export function useMarkNotificationRead() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: string) =>
      unwrap(api.POST("/notifications/{notification}/read", { params: { path: { notification: id } } })),
    onSettled: () => queryClient.invalidateQueries({ queryKey: notificationKeys.all }),
  });
}

export function useMarkAllNotificationsRead() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: () => unwrap(api.POST("/notifications/read-all")),
    onSettled: () => queryClient.invalidateQueries({ queryKey: notificationKeys.all }),
  });
}

export function useUpdateNotificationPreferences() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: { sla_email: boolean }) =>
      (await unwrap(api.PATCH("/auth/notification-preferences", { body: payload }))).data,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: authKeys.me }),
  });
}
