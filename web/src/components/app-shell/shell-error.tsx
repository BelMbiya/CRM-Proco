"use client";

import { CloudOffIcon, RefreshCwIcon } from "lucide-react";

import { Button } from "@/components/ui/button";
import { isApiError } from "@/lib/api/errors";

/**
 * Le profil n'a pas pu être chargé : l'application ne peut pas s'ouvrir. L'utilisateur sait que
 * c'est une panne (et non un chargement lent), peut réessayer et transmettre le code au support.
 */
export function ShellError({ error, onRetry }: { error: unknown; onRetry: () => void }) {
  const apiError = isApiError(error) ? error : null;
  const message = apiError?.message ?? "Une erreur inattendue est survenue.";

  return (
    <main className="grid min-h-svh place-items-center bg-background p-6">
      <div role="alert" className="grid max-w-md justify-items-center gap-4 text-center">
        <span className="grid size-12 place-items-center rounded-full bg-muted">
          <CloudOffIcon className="size-6 text-muted-foreground" aria-hidden />
        </span>
        <h1 className="text-xl font-semibold">Le CRM n’a pas pu s’ouvrir</h1>
        <p className="text-muted-foreground">{message}</p>
        {apiError && apiError.status > 0 ? (
          <p className="text-sm text-muted-foreground tabular-nums">Code {apiError.status}</p>
        ) : null}
        <Button onClick={onRetry}>
          <RefreshCwIcon aria-hidden /> Réessayer
        </Button>
      </div>
    </main>
  );
}
