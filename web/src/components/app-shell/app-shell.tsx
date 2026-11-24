"use client";

import { useQuery } from "@tanstack/react-query";
import { usePathname, useRouter } from "next/navigation";
import { useEffect } from "react";

import { Separator } from "@/components/ui/separator";
import { SidebarInset, SidebarProvider, SidebarTrigger } from "@/components/ui/sidebar";
import { Skeleton } from "@/components/ui/skeleton";
import { meQuery } from "@/features/auth/api";
import { NotificationBell } from "@/features/notifications/components/notification-bell";
import { needsTwoFactorEnrollment } from "@/lib/auth/permissions";
import { BrandingProvider } from "@/components/brand/branding-context";
import type { Branding } from "@/lib/branding";

import { AppSidebar } from "./app-sidebar";
import { CommandPalette } from "./command-palette";
import { KeyboardShortcuts } from "./keyboard-shortcuts";
import { RealtimeBridge } from "./realtime-bridge";

const ENROLLMENT_PATH = "/securite/double-authentification";

/**
 * Coquille de l'application authentifiée.
 * - Charge le profil (GET /v1/auth/me) ; un 401 renvoie à la connexion (géré globalement).
 * - Un rôle à privilèges sans 2FA est conduit à l'enrôlement (l'API le bloque de toute façon).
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
  const { data: user, isPending, isError } = useQuery(meQuery);

  const mustEnroll = user ? needsTwoFactorEnrollment(user) && pathname !== ENROLLMENT_PATH : false;

  useEffect(() => {
    if (mustEnroll) router.replace(ENROLLMENT_PATH);
  }, [mustEnroll, router]);

  if (isPending || isError || !user || mustEnroll) {
    return <ShellSkeleton />;
  }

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
