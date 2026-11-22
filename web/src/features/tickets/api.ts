"use client";

import {
  type QueryClient,
  infiniteQueryOptions,
  keepPreviousData,
  queryOptions,
  useMutation,
  useQueryClient,
} from "@tanstack/react-query";

import { activityKeys } from "@/features/activity/api";
import { api, unwrap } from "@/lib/api/client";
import { isApiError } from "@/lib/api/errors";
import type { components } from "@/lib/api/schema";

import { type TicketFilters, toTicketApiQuery } from "./filters";
import type { TicketDetail, TimelineEvent } from "./model";

/**
 * Accès « tickets » (Repository front). Clés hiérarchiques : une action sur un ticket met à jour
 * sa fiche en cache, puis invalide sa chronologie et les listes (file, historique client).
 */
export const ticketKeys = {
  all: ["tickets"] as const,
  lists: () => [...ticketKeys.all, "list"] as const,
  list: (filters: TicketFilters) => [...ticketKeys.lists(), filters] as const,
  detail: (id: string) => [...ticketKeys.all, "detail", id] as const,
  timeline: (id: string) => [...ticketKeys.all, "timeline", id] as const,
  categories: ["ticket-categories"] as const,
  teams: ["teams"] as const,
};

/** File paginée par curseur : coût constant côté serveur, quelle que soit la profondeur. */
export const ticketsQuery = (filters: TicketFilters) =>
  infiniteQueryOptions({
    queryKey: ticketKeys.list(filters),
    queryFn: ({ pageParam }) =>
      unwrap(
        api.GET("/tickets", {
          params: { query: { ...toTicketApiQuery(filters), ...(pageParam && { cursor: pageParam }) } },
        }),
      ),
    initialPageParam: null as string | null,
    getNextPageParam: (page) => page.meta.next_cursor ?? null,
    placeholderData: keepPreviousData,
    // La file vit : rafraîchie au retour sur l'onglet et toutes les 30 s tant qu'elle est affichée.
    refetchInterval: 30_000,
  });

export const ticketQuery = (id: string) =>
  queryOptions({
    queryKey: ticketKeys.detail(id),
    queryFn: async () => (await unwrap(api.GET("/tickets/{ticket}", { params: { path: { ticket: id } } }))).data,
  });

export const ticketTimelineQuery = (id: string) =>
  queryOptions({
    queryKey: ticketKeys.timeline(id),
    queryFn: async () => {
      const response = await unwrap(api.GET("/tickets/{ticket}/timeline", { params: { path: { ticket: id } } }));

      // Union décrite imparfaitement par l'OpenAPI : typée ici selon App\Queries\Tickets\TicketTimeline.
      return response.data as unknown as TimelineEvent[];
    },
  });

/** Données de référence : changent rarement, mises en cache 5 minutes. */
export const ticketCategoriesQuery = queryOptions({
  queryKey: ticketKeys.categories,
  queryFn: async () => (await unwrap(api.GET("/ticket-categories"))).data,
  staleTime: 5 * 60_000,
});

export const teamsQuery = queryOptions({
  queryKey: ticketKeys.teams,
  queryFn: async () => (await unwrap(api.GET("/teams"))).data,
  staleTime: 5 * 60_000,
});

// --- Mutations ----------------------------------------------------------------------------

function applyTicket(queryClient: QueryClient, ticket: TicketDetail) {
  queryClient.setQueryData(ticketKeys.detail(ticket.id), ticket);
  void queryClient.invalidateQueries({ queryKey: ticketKeys.timeline(ticket.id) });
  void queryClient.invalidateQueries({ queryKey: ticketKeys.lists() });
  // Créer, prendre, résoudre ou clore change mes compteurs d'activité.
  void queryClient.invalidateQueries({ queryKey: activityKeys.all });
}

/**
 * Conflit de version (412) : quelqu'un a agi sur le ticket entre-temps. On recharge la fiche
 * pour que l'utilisateur décide sur l'état réel, jamais sur une copie périmée.
 */
function refreshOnConflict(queryClient: QueryClient, id: string, error: unknown) {
  if (isApiError(error) && (error.status === 412 || error.status === 409)) {
    void queryClient.invalidateQueries({ queryKey: ticketKeys.detail(id) });
    void queryClient.invalidateQueries({ queryKey: ticketKeys.timeline(id) });
  }
}

type CreatePayload = components["schemas"]["StoreTicketRequest"];

/**
 * Création idempotente : la clé est fixée pour la durée du formulaire. Un double clic ou une
 * relance après coupure réseau renvoie le même ticket au lieu d'en créer un second.
 */
export function useCreateTicket(idempotencyKey: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: CreatePayload) =>
      (await unwrap(api.POST("/tickets", { body: payload, headers: { "Idempotency-Key": idempotencyKey } }))).data,
    onSuccess: (ticket) => applyTicket(queryClient, ticket),
  });
}

export function useClaimTicket(id: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (version: number) =>
      (await unwrap(api.POST("/tickets/{ticket}/claim", { params: { path: { ticket: id } }, body: { version } }))).data,
    onSuccess: (ticket) => applyTicket(queryClient, ticket),
    onError: (error) => refreshOnConflict(queryClient, id, error),
  });
}

type AssignPayload = components["schemas"]["AssignTicketRequest"];

export function useAssignTicket(id: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: AssignPayload) =>
      (await unwrap(api.POST("/tickets/{ticket}/assign", { params: { path: { ticket: id } }, body: payload }))).data,
    onSuccess: (ticket) => applyTicket(queryClient, ticket),
    onError: (error) => refreshOnConflict(queryClient, id, error),
  });
}

type TransitionPayload = components["schemas"]["TransitionTicketRequest"];

export function useTransitionTicket(id: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: TransitionPayload) =>
      (await unwrap(api.POST("/tickets/{ticket}/transitions", { params: { path: { ticket: id } }, body: payload })))
        .data,
    onSuccess: (ticket) => applyTicket(queryClient, ticket),
    onError: (error) => refreshOnConflict(queryClient, id, error),
  });
}

type CommentPayload = components["schemas"]["StoreTicketCommentRequest"];

export function useAddTicketComment(id: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: CommentPayload) =>
      (await unwrap(api.POST("/tickets/{ticket}/comments", { params: { path: { ticket: id } }, body: payload }))).data,
    onSuccess: (_comment, payload) => {
      void queryClient.invalidateQueries({ queryKey: ticketKeys.timeline(id) });
      // La première réponse publique horodate le ticket : la fiche est rafraîchie.
      if (!payload.is_internal) void queryClient.invalidateQueries({ queryKey: ticketKeys.detail(id) });
    },
  });
}

/**
 * Envoi d'une pièce jointe (multipart). Le corps est un FormData transmis tel quel : le navigateur
 * pose lui-même l'en-tête multipart et sa frontière.
 */
export function useUploadAttachment(ticketId: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ file, commentId }: { file: File; commentId?: string }) => {
      const form = new FormData();
      form.append("file", file);
      if (commentId) form.append("comment_id", commentId);

      return (
        await unwrap(
          api.POST("/tickets/{ticket}/attachments", {
            params: { path: { ticket: ticketId } },
            body: form as unknown as components["schemas"]["StoreTicketAttachmentRequest"],
            bodySerializer: (body) => body as unknown as FormData,
          }),
        )
      ).data;
    },
    onSettled: () => void queryClient.invalidateQueries({ queryKey: ticketKeys.timeline(ticketId) }),
  });
}

// --- Exports Excel ------------------------------------------------------------------------

export type TicketExport = components["schemas"]["TicketExportResource"];

export function useRequestTicketExport() {
  return useMutation({
    mutationFn: async (payload: components["schemas"]["StoreTicketExportRequest"]) =>
      (await unwrap(api.POST("/ticket-exports", { body: payload }))).data,
  });
}

/** État d'un export préparé en arrière-plan (scruté par ExportButton). */
export const ticketExportQuery = (id: string) =>
  queryOptions({
    queryKey: [...ticketKeys.all, "export", id] as const,
    queryFn: async () => (await unwrap(api.GET("/ticket-exports/{export}", { params: { path: { export: id } } }))).data,
  });
