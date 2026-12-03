"use client";

import { ChevronDownIcon, FileSpreadsheetIcon, FileTextIcon } from "lucide-react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Spinner } from "@/components/ui/spinner";
import { useTicketPv, useTicketPvExcel } from "@/features/pv/actions";
import { pdfErrorMessage } from "@/lib/pdf/pdfmake";

/**
 * PV du ticket, notes internes exclues : PDF (généré dans le navigateur) ou Excel (produit par
 * l'API). Chaque génération est journalisée côté API.
 */
export function TicketPvButton({ ticketId, reference }: { ticketId: string; reference: string }) {
  const pdf = useTicketPv(ticketId);
  const excel = useTicketPvExcel(ticketId);
  const busy = pdf.isPending || excel.isPending;
  const feedback = { onError: (cause: unknown) => void toast.error(pdfErrorMessage(cause)) };

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button
          variant="ghost"
          size="sm"
          className="ml-auto"
          disabled={busy}
          aria-label={`Télécharger le PV du ticket ${reference}`}
        >
          {busy ? <Spinner data-icon="inline-start" /> : <FileTextIcon data-icon="inline-start" />}
          PV
          <ChevronDownIcon data-icon="inline-end" />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuItem onSelect={() => pdf.mutate(undefined, feedback)}>
          <FileTextIcon />
          PDF
        </DropdownMenuItem>
        <DropdownMenuItem onSelect={() => excel.mutate(undefined, feedback)}>
          <FileSpreadsheetIcon />
          Excel (.xlsx)
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
