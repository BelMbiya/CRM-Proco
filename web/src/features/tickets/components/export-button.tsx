"use client";

import { useQueryClient } from "@tanstack/react-query";
import { FileSpreadsheetIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { downloadFile } from "@/lib/api/download";
import { isApiError } from "@/lib/api/errors";

import { ticketExportQuery, useRequestTicketExport } from "../api";
import { exportDownloadUrl } from "../attachments";
import { type TicketFilters, toExportPayload } from "../filters";

const POLL_INTERVAL_MS = 3_000;
/** Au-delà (15 min), on cesse d'attendre : l'export reste listé côté serveur jusqu'à expiration. */
const MAX_POLLS = 300;

/**
 * Télécharge l'export sans quitter la page. Passe par `downloadFile` (fetch avec cookies) :
 * un simple lien arriverait à l'API sans session (front en `no-referrer`).
 */
function download(exportId: string) {
  downloadFile(exportDownloadUrl(exportId), "tickets.xlsx").catch((cause: unknown) =>
    toast.error(isApiError(cause) ? (cause.detail ?? cause.message) : "Téléchargement impossible."),
  );
}

function wait(ms: number, signal: AbortSignal): Promise<void> {
  return new Promise((resolve, reject) => {
    const timer = window.setTimeout(resolve, ms);
    signal.addEventListener("abort", () => {
      window.clearTimeout(timer);
      reject(signal.reason);
    });
  });
}

/**
 * Export Excel de la file telle qu'affichée. Petit volume : fichier immédiat. Gros volume :
 * préparé en arrière-plan, suivi par scrutation (annulée si l'agent quitte la page), puis
 * proposé au téléchargement (lien valable 24 h).
 */
export function ExportButton({ filters }: { filters: TicketFilters }) {
  const queryClient = useQueryClient();
  const request = useRequestTicketExport();
  const [tracking, setTracking] = useState(false);
  const aborter = useRef<AbortController | null>(null);

  useEffect(() => () => aborter.current?.abort(), []);

  const track = async (id: string) => {
    const controller = new AbortController();
    aborter.current = controller;
    const toastId = toast.loading("Export volumineux : préparation en cours, vous pouvez continuer à travailler.");
    setTracking(true);

    try {
      for (let attempt = 0; attempt < MAX_POLLS; attempt++) {
        await wait(POLL_INTERVAL_MS, controller.signal);
        const state = await queryClient.fetchQuery({ ...ticketExportQuery(id), staleTime: 0 });

        if (state.status === "ready") {
          toast.success(`Export prêt : ${state.row_count ?? 0} ticket(s).`, {
            id: toastId,
            duration: 15_000,
            action: { label: "Télécharger", onClick: () => download(state.id) },
          });
          return;
        }
        if (state.status === "failed") {
          toast.error(state.error ?? "L'export a échoué.", { id: toastId });
          return;
        }
      }
      toast.error("L'export prend plus de temps que prévu. Réessayez plus tard.", { id: toastId });
    } catch {
      toast.dismiss(toastId);
    } finally {
      setTracking(false);
    }
  };

  const start = async () => {
    try {
      const result = await request.mutateAsync(toExportPayload(filters));

      if (result.status === "ready") {
        download(result.id);
        toast.success(`Export de ${result.row_count ?? 0} ticket(s) téléchargé.`);
      } else {
        void track(result.id);
      }
    } catch (error) {
      toast.error(isApiError(error) ? (error.detail ?? error.message) : "Export impossible.");
    }
  };

  const busy = request.isPending || tracking;

  return (
    <Button variant="outline" onClick={() => void start()} disabled={busy}>
      {busy ? <Spinner data-icon="inline-start" /> : <FileSpreadsheetIcon data-icon="inline-start" />}
      Exporter
    </Button>
  );
}
