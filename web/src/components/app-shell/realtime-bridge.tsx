"use client";

import { useQueryClient } from "@tanstack/react-query";
import { useEffect } from "react";

import { activityKeys } from "@/features/activity/api";
import { notificationKeys } from "@/features/notifications/api";
import { ticketKeys } from "@/features/tickets/api";
import { type CurrentUser, can } from "@/lib/auth/permissions";
import { getEcho } from "@/lib/realtime/echo";
import { remoteChanges } from "@/lib/realtime/remote-changes";

type TicketChangedPayload = {
  ticket: string;
  action: string;
  actor: { id: string; name: string } | null;
  version: number;
};

/**
 * Pont temps réel (US-2.4) : abonne l'utilisateur à ses canaux privés et traduit chaque message
 * en invalidation ciblée du cache — les écrans se mettent à jour en relisant l'API, avec les
 * droits du moment. Aucun rendu ; sans configuration temps réel, ne fait rien (repli périodique).
 *
 * Canaux : personnel (notifications, tickets assignés/créés), équipe (sa file), global (« voir tout »).
 */
export function RealtimeBridge({ user }: { user: CurrentUser }) {
  const queryClient = useQueryClient();
  const teamId = user.team?.id ?? null;
  const seesAll = can(user, "tickets.view-all");

  useEffect(() => {
    const echo = getEcho();
    if (!echo) return;

    const onTicketChanged = (payload: TicketChangedPayload) => {
      // Mes propres actions sont déjà reflétées par les réponses de l'API.
      if (payload.actor?.id === user.id) return;

      void queryClient.invalidateQueries({ queryKey: ticketKeys.lists() });
      void queryClient.invalidateQueries({ queryKey: ticketKeys.detail(payload.ticket) });
      void queryClient.invalidateQueries({ queryKey: ticketKeys.timeline(payload.ticket) });
      // Compteurs d'activité (les miens ou ceux de mon équipe) : un collègue a pu résoudre ou clore.
      void queryClient.invalidateQueries({ queryKey: activityKeys.all });

      if (payload.actor) {
        remoteChanges.record(payload.ticket, { actor: payload.actor.name, action: payload.action, at: Date.now() });
      }
    };

    const names = [`users.${user.id}`, ...(teamId ? [`teams.${teamId}`] : []), ...(seesAll ? ["tickets"] : [])];

    for (const name of names) {
      const channel = echo.private(name).listen(".ticket.changed", onTicketChanged);

      if (name === `users.${user.id}`) {
        channel.notification(() => void queryClient.invalidateQueries({ queryKey: notificationKeys.all }));
      }
    }

    return () => names.forEach((name) => echo.leave(name));
  }, [queryClient, user.id, teamId, seesAll]);

  return null;
}
