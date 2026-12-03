"use client";

import { CopyIcon, DownloadIcon } from "lucide-react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";

/**
 * Codes de récupération fraîchement générés : grille lisible + copier / télécharger.
 * Partagé par l'enrôlement 2FA et la régénération (une seule présentation, un seul format de fichier).
 */
export function RecoveryCodesList({ codes, email }: { codes: readonly string[]; email: string }) {
  const generatedAt = new Date().toLocaleString("fr-FR");
  const text = `Codes de récupération — ${email}\nGénérés le ${generatedAt}. Les codes précédents ne sont plus valables.\n\n${codes.join("\n")}\n`;

  return (
    <div className="grid gap-4">
      <ul className="grid grid-cols-2 gap-2 rounded-lg border bg-muted/40 p-4 font-mono text-sm sm:grid-cols-4">
        {codes.map((code) => (
          <li key={code} className="tabular">
            {code}
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap gap-2">
        <Button
          variant="outline"
          onClick={async () => {
            try {
              await navigator.clipboard.writeText(text);
              toast.success("Codes copiés dans le presse-papiers.");
            } catch {
              toast.error("Copie impossible : téléchargez le fichier.");
            }
          }}
        >
          <CopyIcon data-icon="inline-start" />
          Copier
        </Button>
        <Button
          variant="outline"
          onClick={() => {
            const url = URL.createObjectURL(new Blob([text], { type: "text/plain;charset=utf-8" }));
            const link = Object.assign(document.createElement("a"), { href: url, download: "codes-recuperation.txt" });
            link.click();
            URL.revokeObjectURL(url);
          }}
        >
          <DownloadIcon data-icon="inline-start" />
          Télécharger
        </Button>
      </div>
    </div>
  );
}
