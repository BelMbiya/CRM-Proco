"use client";

import { useQueryClient } from "@tanstack/react-query";
import { WrenchIcon } from "lucide-react";
import { useEffect, useState, useSyncExternalStore } from "react";

import { Button } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { maintenance } from "@/lib/api/maintenance";

const RETRY_SECONDS = 15;

/**
 * Écran « Maintenance en cours » : recouvre l'application tant que l'API répond 503, réessaie seul
 * toutes les 15 s (requêtes actives relancées) et disparaît à la première réponse réussie.
 * Les saisies en cours restent dans la page en dessous : rien n'est perdu.
 */
export function MaintenanceScreen() {
  const active = useSyncExternalStore(maintenance.subscribe, maintenance.isActive, maintenance.isActiveOnServer);
  const queryClient = useQueryClient();
  const [checking, setChecking] = useState(false);

  useEffect(() => {
    if (!active) return;

    const retry = () => {
      setChecking(true);
      void queryClient.refetchQueries({ type: "active" }).finally(() => setChecking(false));
    };
    const timer = window.setInterval(retry, RETRY_SECONDS * 1000);

    return () => window.clearInterval(timer);
  }, [active, queryClient]);

  if (!active) return null;

  return (
    <div
      role="alertdialog"
      aria-modal="true"
      aria-labelledby="maintenance-title"
      aria-describedby="maintenance-description"
      className="fixed inset-0 z-[100] grid place-items-center bg-background/95 p-6 backdrop-blur-sm"
    >
      <div className="grid max-w-md justify-items-center gap-4 text-center">
        <span className="grid size-12 place-items-center rounded-full bg-muted">
          <WrenchIcon className="size-6 text-muted-foreground" aria-hidden />
        </span>
        <h2 id="maintenance-title" className="text-xl font-semibold">
          Maintenance en cours
        </h2>
        <p id="maintenance-description" className="text-muted-foreground">
          Le CRM est en cours de mise à jour et revient dans quelques instants. Vos saisies sont conservées : la page
          reprendra automatiquement.
        </p>
        <p className="flex items-center gap-2 text-sm text-muted-foreground" aria-live="polite">
          {checking ? (
            <>
              <Spinner className="size-3.5" /> Vérification…
            </>
          ) : (
            `Nouvelle tentative toutes les ${RETRY_SECONDS} secondes.`
          )}
        </p>
        <Button
          variant="outline"
          disabled={checking}
          onClick={() => {
            setChecking(true);
            void queryClient.refetchQueries({ type: "active" }).finally(() => setChecking(false));
          }}
        >
          Réessayer maintenant
        </Button>
      </div>
    </div>
  );
}
