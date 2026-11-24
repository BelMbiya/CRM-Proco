"use client";

import { FileTextIcon } from "lucide-react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { useTicketPv } from "@/features/pv/actions";
import { isApiError } from "@/lib/api/errors";

/**
 * PV du ticket (US-3.7) : généré dans le navigateur (Web Worker), notes internes exclues.
 * La génération est journalisée côté API avant le rendu.
 */
export function TicketPvButton({ ticketId, reference }: { ticketId: string; reference: string }) {
  const pv = useTicketPv(ticketId);

  return (
    <Button
      variant="ghost"
      size="sm"
      className="ml-auto"
      disabled={pv.isPending}
      aria-label={`Télécharger le PV du ticket ${reference}`}
      onClick={() =>
        pv.mutate(undefined, {
          onError: (cause) =>
            toast.error(isApiError(cause) ? (cause.detail ?? cause.message) : "Génération du PV impossible."),
        })
      }
    >
      {pv.isPending ? <Spinner data-icon="inline-start" /> : <FileTextIcon data-icon="inline-start" />}
      PV (PDF)
    </Button>
  );
}
