"use client";

import { MutationCache, QueryCache, QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { setNonce } from "get-nonce";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { MaintenanceScreen } from "@/components/app-shell/maintenance-screen";
import { ThemeProvider } from "@/components/theme/theme-provider";
import { Toaster } from "@/components/ui/sonner";
import { TooltipProvider } from "@/components/ui/tooltip";
import { ApiError } from "@/lib/api/errors";
import { maintenance } from "@/lib/api/maintenance";
import type { Theme } from "@/lib/theme";

import { ENROLLMENT_PATH, INITIAL_PASSWORD_PATH } from "@/lib/auth/permissions";

/**
 * Fournisseurs globaux. Réactions transverses aux erreurs d'API, en un seul point :
 *  - 401 → retour à la connexion (session expirée, compte désactivé) ;
 *  - 403 « password-change-required » → choix du mot de passe (première connexion) ;
 *  - 403 « two-factor-enrollment-required » → enrôlement 2FA ;
 *  - 503 « service-unavailable » → écran de maintenance, retiré à la première réponse réussie.
 */
export function Providers({
  initialTheme,
  nonce,
  children,
}: {
  initialTheme: Theme;
  nonce?: string;
  children: React.ReactNode;
}) {
  const router = useRouter();

  // Les dialogues Radix verrouillent le défilement via un <style> injecté (react-remove-scroll) :
  // il reçoit le nonce de la requête, sinon la CSP de production le bloquerait.
  useState(() => {
    if (nonce && typeof window !== "undefined") setNonce(nonce);
  });

  const [queryClient] = useState(() => {
    const onError = (error: unknown) => {
      maintenance.report(error);
      if (!(error instanceof ApiError)) return;

      if (error.status === 401 && !window.location.pathname.startsWith("/connexion")) {
        const redirect = encodeURIComponent(window.location.pathname + window.location.search);
        router.replace(`/connexion?redirect=${redirect}`);
      }

      if (error.is("password-change-required") && window.location.pathname !== INITIAL_PASSWORD_PATH) {
        router.replace(INITIAL_PASSWORD_PATH);
      }

      if (error.is("two-factor-enrollment-required") && window.location.pathname !== ENROLLMENT_PATH) {
        router.replace(ENROLLMENT_PATH);
      }
    };

    return new QueryClient({
      queryCache: new QueryCache({ onError, onSuccess: () => maintenance.recovered() }),
      mutationCache: new MutationCache({ onError, onSuccess: () => maintenance.recovered() }),
      defaultOptions: {
        queries: {
          staleTime: 30_000,
          refetchOnWindowFocus: true,
          // Une erreur client (4xx) ne se corrige pas en réessayant ; une coupure réseau, si.
          retry: (failureCount, error) =>
            failureCount < 2 && (!(error instanceof ApiError) || error.status === 0 || error.status >= 500),
        },
        mutations: { retry: false },
      },
    });
  });

  return (
    <QueryClientProvider client={queryClient}>
      <ThemeProvider initialTheme={initialTheme}>
        <TooltipProvider delayDuration={300}>
          {children}
          <MaintenanceScreen />
          <Toaster />
        </TooltipProvider>
      </ThemeProvider>
    </QueryClientProvider>
  );
}
