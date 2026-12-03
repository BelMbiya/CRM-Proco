"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

import { BrandMark } from "@/components/brand/brand-mark";
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarGroup,
  SidebarGroupContent,
  SidebarGroupLabel,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuBadge,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarRail,
} from "@/components/ui/sidebar";
import { useUnreadTickets } from "@/features/notifications/api";
import type { CurrentUser } from "@/lib/auth/permissions";
import type { Branding } from "@/lib/branding";
import { activeHref, visibleNavigation } from "@/lib/navigation/navigation";

import { UserMenu } from "./user-menu";

export function AppSidebar({ user, branding }: { user: CurrentUser; branding: Branding }) {
  const pathname = usePathname();
  const groups = visibleNavigation(user);
  // Pastille : tickets qui ont du nouveau pour moi (assignation, réponse, note interne).
  const unreadTickets = useUnreadTickets().size;
  const badges: Partial<Record<string, number>> = { "/tickets": unreadTickets };
  const active = activeHref(
    pathname,
    groups.flatMap((group) => group.items.map((item) => item.href)),
  );

  return (
    <Sidebar collapsible="icon">
      <SidebarHeader className="h-16 justify-center border-b border-sidebar-border px-3 group-data-[collapsible=icon]:px-1">
        <Link href="/" className="rounded-md focus-visible:outline-2" aria-label="Accueil">
          <BrandMark branding={branding} />
        </Link>
      </SidebarHeader>

      <SidebarContent>
        {groups.map((group) => (
          <SidebarGroup key={group.label}>
            <SidebarGroupLabel>{group.label}</SidebarGroupLabel>
            <SidebarGroupContent>
              <SidebarMenu>
                {group.items.map((item) => (
                  <SidebarMenuItem key={item.href}>
                    <SidebarMenuButton asChild isActive={item.href === active} tooltip={item.label}>
                      <Link href={item.href}>
                        <item.icon />
                        <span>{item.label}</span>
                      </Link>
                    </SidebarMenuButton>
                    {(badges[item.href] ?? 0) > 0 && (
                      <SidebarMenuBadge
                        className="rounded-full bg-primary text-primary-foreground peer-hover/menu-button:text-primary-foreground peer-data-active/menu-button:text-primary-foreground"
                        aria-label={`${badges[item.href]} ticket${(badges[item.href] ?? 0) > 1 ? "s" : ""} avec du nouveau`}
                      >
                        {(badges[item.href] ?? 0) > 99 ? "99+" : badges[item.href]}
                      </SidebarMenuBadge>
                    )}
                  </SidebarMenuItem>
                ))}
              </SidebarMenu>
            </SidebarGroupContent>
          </SidebarGroup>
        ))}
      </SidebarContent>

      <SidebarFooter className="border-t border-sidebar-border">
        <UserMenu user={user} />
      </SidebarFooter>
      <SidebarRail />
    </Sidebar>
  );
}
