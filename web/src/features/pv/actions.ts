"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { useBranding } from "@/components/brand/branding-context";
import { meQuery } from "@/features/auth/api";
import type { CallRecord, CallRow } from "@/features/campaigns/api";
import { ticketQuery, ticketTimelineQuery } from "@/features/tickets/api";
import { api, unwrap } from "@/lib/api/client";
import { downloadFile, saveBlob } from "@/lib/api/download";
import { API_URL } from "@/lib/env";
import { loadPdfLogo } from "@/lib/pdf/logo";
import { renderPdf } from "@/lib/pdf/render";

import { type PdfContext, callPvDocument, callsBookDocument, ticketPvDocument } from "./documents";

/** Au-delà, un recueil devient illisible et lourd : on invite à filtrer. */
export const MAX_BOOK_CALLS = 200;

const stamp = () => new Date().toISOString().slice(0, 10);
const slug = (text: string) =>
  text
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-|-$/g, "");

export /** Contexte d'un PDF : entreprise, auteur, date, et logo de l'entreprise (chargé une fois). */
function usePdfContext(): () => Promise<PdfContext> {
  const branding = useBranding();
  const { data: user } = useQuery(meQuery);
  return async () => ({
    company: branding.companyName,
    generatedBy: user?.name ?? "",
    generatedAt: new Date(),
    logo: branding.logoUrl ? await loadPdfLogo() : null,
  });
}

async function fetchCall(campaignId: string, callId: string): Promise<CallRecord> {
  return (
    await unwrap(
      api.GET("/campaigns/{campaign}/calls/{attempt}", { params: { path: { campaign: campaignId, attempt: callId } } }),
    )
  ).data;
}

/**
 * PV d'un appel : données (droits vérifiés par l'API), trace d'audit, rendu dans le worker,
 * enregistrement. Si la trace est refusée, aucun PDF n'est produit.
 */
export function useCallPv(campaignId: string) {
  const context = usePdfContext();

  return useMutation({
    mutationFn: async (callId: string) => {
      const record = await fetchCall(campaignId, callId);
      await unwrap(
        api.POST("/campaigns/{campaign}/calls/{attempt}/pv", {
          params: { path: { campaign: campaignId, attempt: callId } },
        }),
      );
      const blob = await renderPdf(callPvDocument(record, await context()));
      saveBlob(blob, `pv-appel-${slug(record.contact.phone)}-${stamp()}.pdf`);
    },
  });
}

/** PV d'un appel en Excel, produit et tracé par l'API (mêmes droits que le PDF). */
export function useCallPvExcel(campaignId: string) {
  return useMutation({
    mutationFn: (callId: string) =>
      downloadFile(`${API_URL}/v1/campaigns/${campaignId}/calls/${callId}/pv/excel`, "pv-appel.xlsx"),
  });
}

/** PV d'un ticket en Excel (notes internes exclues par l'API). */
export function useTicketPvExcel(ticketId: string) {
  return useMutation({
    mutationFn: () => downloadFile(`${API_URL}/v1/tickets/${ticketId}/pv/excel`, "pv-ticket.xlsx"),
  });
}

/** Recueil des PV d'une sélection (mêmes filtres que la liste), 200 appels au plus. */
export function useCallsBook(campaignId: string) {
  const context = usePdfContext();

  return useMutation({
    mutationFn: async (filters: {
      from?: string;
      to?: string;
      agent?: string;
      outcome?: CallRow["outcome"]["value"];
    }) => {
      const calls: CallRow[] = [];
      let cursor: string | undefined;

      do {
        const page = await unwrap(
          api.GET("/campaigns/{campaign}/calls", {
            params: { path: { campaign: campaignId }, query: { ...filters, ...(cursor && { cursor }) } },
          }),
        );
        calls.push(...page.data);
        cursor = page.meta.next_cursor ?? undefined;
      } while (cursor && calls.length < MAX_BOOK_CALLS);

      if (calls.length === 0) throw new Error("Aucun appel ne correspond à ces filtres.");
      const selection = calls.slice(0, MAX_BOOK_CALLS);

      // Campagne et questionnaire (figé depuis le lancement) : lus sur le premier appel.
      const meta = await fetchCall(campaignId, selection[0]!.id);
      await Promise.all(
        selection.map((call) =>
          unwrap(
            api.POST("/campaigns/{campaign}/calls/{attempt}/pv", {
              params: { path: { campaign: campaignId, attempt: call.id } },
            }),
          ),
        ),
      );

      const blob = await renderPdf(callsBookDocument(selection, meta, await context()));
      saveBlob(blob, `pv-${slug(meta.campaign.name)}-${stamp()}.pdf`);
      return selection.length;
    },
  });
}

/** PV d'un ticket (notes internes exclues). */
export function useTicketPv(ticketId: string) {
  const queryClient = useQueryClient();
  const context = usePdfContext();

  return useMutation({
    mutationFn: async () => {
      const [ticket, timeline] = await Promise.all([
        queryClient.fetchQuery(ticketQuery(ticketId)),
        queryClient.fetchQuery(ticketTimelineQuery(ticketId)),
      ]);
      await unwrap(api.POST("/tickets/{ticket}/pv", { params: { path: { ticket: ticketId } } }));
      const blob = await renderPdf(ticketPvDocument(ticket, timeline, await context()));
      saveBlob(blob, `pv-${ticket.reference}.pdf`);
    },
  });
}
