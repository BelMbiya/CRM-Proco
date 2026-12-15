"use client";

import Echo from "laravel-echo";
import Pusher from "pusher-js";

import { XSRF_COOKIE, XSRF_HEADER, ensureCsrfCookie, readCookie } from "@/lib/api/csrf";
import { API_URL, REALTIME, resolveRealtimeTarget } from "@/lib/env";

/**
 * Client temps réel unique (Singleton) vers Reverb. Absent (null) côté serveur ou sans
 * configuration : l'interface retombe alors sur le rafraîchissement périodique.
 *
 * Les canaux sont PRIVÉS : chaque abonnement est autorisé par l'API (POST /v1/broadcasting/auth)
 * avec la session de l'utilisateur et son jeton CSRF — mêmes règles que pour lire les tickets.
 */
let instance: Echo<"reverb"> | null = null;

export function getEcho(): Echo<"reverb"> | null {
  if (typeof window === "undefined" || !REALTIME) return null;
  if (instance) return instance;

  const target = resolveRealtimeTarget(REALTIME, new URL(window.location.href));

  instance = new Echo({
    broadcaster: "reverb",
    key: REALTIME.key,
    wsHost: target.host,
    wsPort: target.port,
    wssPort: target.port,
    forceTLS: target.tls,
    enabledTransports: ["ws", "wss"],
    Pusher,
    authorizer: (channel: { name: string }) => ({
      authorize: (
        socketId: string,
        callback: (error: Error | null, data: { auth: string; channel_data?: string } | null) => void,
      ) => {
        void (async () => {
          try {
            await ensureCsrfCookie();
            const response = await fetch(`${API_URL}/v1/broadcasting/auth`, {
              method: "POST",
              credentials: "include",
              headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                [XSRF_HEADER]: readCookie(XSRF_COOKIE) ?? "",
              },
              body: JSON.stringify({ socket_id: socketId, channel_name: channel.name }),
            });

            if (!response.ok) throw new Error(`Abonnement refusé (${response.status}).`);
            callback(null, (await response.json()) as { auth: string; channel_data?: string });
          } catch (error) {
            callback(error instanceof Error ? error : new Error("Abonnement impossible."), null);
          }
        })();
      },
    }),
  });

  return instance;
}

/** À la déconnexion : fermer le WebSocket (plus aucun événement pour la session terminée). */
export function disconnectEcho(): void {
  instance?.disconnect();
  instance = null;
}
