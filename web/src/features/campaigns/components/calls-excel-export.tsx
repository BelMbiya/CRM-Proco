"use client";

import { useQuery } from "@tanstack/react-query";
import { FileSpreadsheetIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { downloadFile } from "@/lib/api/download";
import { isApiError } from "@/lib/api/errors";
import { API_URL } from "@/lib/env";

import { type ResultFilters, campaignExportQuery, useRequestCampaignExport } from "../api";

function errorText(cause: unknown, fallback: string): string {
  return isApiError(cause) ? (cause.detail ?? cause.message) : cause instanceof Error ? cause.message : fallback;
}

/**
 * Tous les PV en un seul Excel (une ligne par appel, une colonne par question), avec les filtres de
 * la liste. L'API impose le périmètre : un agent n'exporte que ses appels. Demande, suivi (relu toutes les 2 s), téléchargement automatique quand il est prêt.
 */
export function CallsExcelExport({ campaignId, filters }: { campaignId: string; filters: ResultFilters }) {
  const request = useRequestCampaignExport(campaignId);
  const [exportId, setExportId] = useState<string | null>(null);
  const status = useQuery({ ...campaignExportQuery(campaignId, exportId ?? ""), enabled: exportId !== null });
  // Exports déjà traités : un même export n'est téléchargé (ou signalé en échec) qu'une seule fois,
  // même si l'effet est rejoué (mode strict, nouveau rendu).
  const handled = useRef(new Set<string>());
  const state = status.data?.status;

  useEffect(() => {
    if (!exportId || handled.current.has(exportId) || (state !== "ready" && state !== "failed")) return;
    handled.current.add(exportId);

    if (state === "failed") {
      toast.error(status.data?.error ?? "L'export a échoué.");
      return;
    }
    const rows = status.data?.row_count ?? 0;
    downloadFile(`${API_URL}/v1/campaigns/${campaignId}/exports/${exportId}/download`, "resultats.xlsx")
      .then(() => toast.success(`Export prêt : ${rows} appel(s).`))
      .catch((cause: unknown) => toast.error(errorText(cause, "Téléchargement impossible.")));
  }, [campaignId, exportId, state, status.data]);

  const busy = request.isPending || (exportId !== null && state !== "ready" && state !== "failed");
  // « En file d'attente » tant qu'aucun worker n'a pris la demande : l'attente n'est pas confondue avec
  // la préparation. Le serveur met en échec une demande bloquée (message affiché), le bouton se libère.
  const label = !busy ? "Tous les PV (Excel)" : state === "processing" ? "Préparation…" : "En file d'attente…";

  return (
    <Button
      variant="outline"
      size="sm"
      disabled={busy}
      onClick={() =>
        request.mutate(filters, {
          onSuccess: (created) => setExportId(created.id),
          onError: (cause) => toast.error(errorText(cause, "Export impossible.")),
        })
      }
    >
      {busy ? <Spinner data-icon="inline-start" /> : <FileSpreadsheetIcon data-icon="inline-start" />}
      {label}
    </Button>
  );
}
