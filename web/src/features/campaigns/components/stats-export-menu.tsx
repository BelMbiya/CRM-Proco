"use client";

import { ChevronDownIcon, DownloadIcon, FileSpreadsheetIcon, FileTextIcon } from "lucide-react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Spinner } from "@/components/ui/spinner";
import { pdfErrorMessage } from "@/lib/pdf/pdfmake";

import type { StatsFilters } from "../stats";
import { useStatsExcel, useStatsPdf } from "../stats-export";
import type { StatsPdfScope } from "../stats-pdf";

/** Export des statistiques affichées (filtres de la page), en Excel ou en PDF. */
export function StatsExportMenu({
  filters,
  scope,
  disabled,
}: {
  filters: StatsFilters;
  scope: StatsPdfScope;
  disabled: boolean;
}) {
  const excel = useStatsExcel();
  const pdf = useStatsPdf();
  const busy = excel.isPending || pdf.isPending;
  const feedback = (done: string) => ({
    onSuccess: () => toast.success(done),
    onError: (cause: unknown) => toast.error(pdfErrorMessage(cause)),
  });

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="outline" disabled={disabled || busy}>
          {busy ? <Spinner data-icon="inline-start" /> : <DownloadIcon data-icon="inline-start" />}
          {busy ? "Préparation…" : "Exporter"}
          <ChevronDownIcon data-icon="inline-end" />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuItem onSelect={() => excel.mutate(filters, feedback("Fichier Excel téléchargé."))}>
          <FileSpreadsheetIcon />
          Excel (.xlsx)
        </DropdownMenuItem>
        <DropdownMenuItem onSelect={() => pdf.mutate({ filters, scope }, feedback("PDF téléchargé."))}>
          <FileTextIcon />
          PDF
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
