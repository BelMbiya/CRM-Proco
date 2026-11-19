import { cookies } from "next/headers";

import { AppShell } from "@/components/app-shell/app-shell";
import { getBranding } from "@/lib/branding";

export default async function AppLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  const [cookieStore, branding] = await Promise.all([cookies(), getBranding()]);
  // État replié/déplié de la barre latérale, mémorisé par le composant Sidebar.
  const defaultSidebarOpen = cookieStore.get("sidebar_state")?.value !== "false";

  return (
    <AppShell branding={branding} defaultSidebarOpen={defaultSidebarOpen}>
      {children}
    </AppShell>
  );
}
