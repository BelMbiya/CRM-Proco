"use client";

import { useQuery } from "@tanstack/react-query";
import { usePathname, useRouter } from "next/navigation";
import { useEffect } from "react";

import { Separator } from "@/components/ui/separator";
import { SidebarInset, SidebarProvider, SidebarTrigger } from "@/components/ui/sidebar";
import { Skeleton } from "@/components/ui/skeleton";
import { meQuery } from "@/features/auth/api";
import { NotificationBell } from "@/features/notifications/components/notification-bell";
import { isApiError } from "@/lib/api/errors";
import { requiredSetupPath } from "@/lib/auth/permissions";
import { BrandingProvider } from "@/components/brand/branding-context";
import type { Branding } from "@/lib/branding";

import { AppSidebar } from "./app-sidebar";
import { CommandPalette } from "./command-palette";
import { KeyboardShortcuts } from "./keyboard-shortcuts";
import { RealtimeBridge } from "./realtime-bridge";
import { ShellError } from "./shell-error";

/**
 * Coquille de l'application authentifiée.
 * - Charge le profil (GET /v1/auth/me) ; un 401 renvoie à la connexion (géré globalement).
 * - Un mot de passe temporaire conduit d'abord à son remplacement, puis un rôle à privilèges sans
 *   2FA est conduit à l'enrôlement (l'API bloque de toute façon le reste).
 * Ce contrôle est un confort d'interface : la sécurité est assurée par l'API.
 */
export function AppShell({
  branding,
  defaultSidebarOpen,
  children,
}: {
  branding: Branding;
  defaultSidebarOpen: boolean;
  children: React.ReactNode;
}) {
  const router = useRouter();
  const pathname = usePathname();
  const { data: user, error, refetch } = useQuery(meQuery);

  const setupPath = user ? requiredSetupPath(user) : null;
  const redirecting = setupPath !== null && pathname !== setupPath;

  useEffect(() => {
    if (redirecting && setupPath) router.replace(setupPath);
  }, [redirecting, setupPath, router]);

  // Session expirée ou compte à mettre en règle : la redirection globale (Providers) est en cours.
  if (redirecting || (error && isRedirectingError(error))) return <ShellSkeleton />;

  if (!user) {
    return error ? <ShellError error={error} onRetry={() => void refetch()} /> : <ShellSkeleton />;
  }

  // Profil déjà connu : l'échec d'une simple actualisation ne démonte pas l'écran ni ses saisies.

  return (
    <BrandingProvider branding={branding}>
      <SidebarProvider defaultOpen={defaultSidebarOpen}>
        <AppSidebar user={user} branding={branding} />
        <SidebarInset>
          <header className="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-2 border-b bg-background/85 px-4 backdrop-blur-sm">
            <SidebarTrigger className="-ml-1" />
            <Separator orientation="vertical" className="mx-1 data-[orientation=vertical]:h-4" />
            <div className="ml-auto flex items-center gap-2">
              <CommandPalette user={user} />
              <NotificationBell />
            </div>
            <RealtimeBridge user={user} />
            <KeyboardShortcuts user={user} />
          </header>
          <div className="flex-1 px-4 py-6 sm:px-6 lg:px-8">{children}</div>
        </SidebarInset>
      </SidebarProvider>
    </BrandingProvider>
  );
}

function isRedirectingError(error: unknown): boolean {
  return (
    isApiError(error) &&
    (error.status === 401 || error.is("password-change-required") || error.is("two-factor-enrollment-required"))
  );
}

function ShellSkeleton() {
  return (
    <div className="flex min-h-svh" aria-busy="true" aria-label="Chargement">
      <div className="hidden w-64 shrink-0 border-r bg-sidebar p-3 md:block">
        <Skeleton className="mb-6 h-8 w-32" />
        <div className="space-y-2">
          <Skeleton className="h-7 w-full" />
          <Skeleton className="h-7 w-5/6" />
          <Skeleton className="h-7 w-4/6" />
        </div>
      </div>
      <div className="flex-1">
        <div className="h-14 border-b" />
        <div className="space-y-4 p-8">
          <Skeleton className="h-8 w-64" />
          <Skeleton className="h-32 w-full max-w-3xl" />
        </div>
      </div>
    </div>
  );
}
