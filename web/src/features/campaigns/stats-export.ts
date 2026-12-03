"use client";

import { useMutation } from "@tanstack/react-query";

import { usePdfContext } from "@/features/pv/actions";
import { api, unwrap } from "@/lib/api/client";
import { downloadFile, saveBlob } from "@/lib/api/download";
import { API_URL } from "@/lib/env";
import { renderPdf } from "@/lib/pdf/render";

import { type StatsFilters, toStatsQuery } from "./stats";
import { type StatsPdfScope, statsDocument } from "./stats-pdf";

/** Excel des statistiques, produit par l'API avec les mêmes filtres que l'écran. */
export function useStatsExcel() {
  return useMutation({
    mutationFn: (filters: StatsFilters) => {
      const query = new URLSearchParams(toStatsQuery(filters)).toString();
      return downloadFile(
        `${API_URL}/v1/campaigns/statistics/export${query ? `?${query}` : ""}`,
        "statistiques-appels.xlsx",
      );
    },
  });
}

/**
 * PDF des statistiques : chiffres relus (périmètre imposé par l'API), trace d'audit, rendu dans le
 * worker. Si la trace est refusée, aucun PDF n'est produit.
 */
export function useStatsPdf() {
  const context = usePdfContext();

  return useMutation({
    mutationFn: async ({ filters, scope }: { filters: StatsFilters; scope: StatsPdfScope }) => {
      const query = toStatsQuery(filters);
      const { data } = await unwrap(api.GET("/campaigns/statistics", { params: { query } }));
      await unwrap(api.POST("/campaigns/statistics/pdf", { body: query }));
      const blob = await renderPdf(statsDocument(data, scope, await context()));
      saveBlob(blob, `statistiques-appels-${data.period.from}-${data.period.to}.pdf`);
    },
  });
}
