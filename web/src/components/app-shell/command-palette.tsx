"use client";

import { useQuery } from "@tanstack/react-query";
import { BookmarkIcon, LogOutIcon, MonitorIcon, MoonIcon, SearchIcon, SunIcon } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";

import { useTheme } from "@/components/theme/theme-provider";
import { Button } from "@/components/ui/button";
import {
  Command,
  CommandDialog,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
  CommandSeparator,
} from "@/components/ui/command";
import { Kbd } from "@/components/ui/kbd";
import { savedViewHref, savedViewsQuery } from "@/features/tickets/saved-views";
import { type CurrentUser, can } from "@/lib/auth/permissions";
import { ACCOUNT_LINKS, visibleNavigation } from "@/lib/navigation/navigation";

import { useSignOut } from "./user-menu";

/**
 * Palette de commandes (Ctrl+K / ⌘K) : aller à une page ou lancer une action au clavier.
 * Même source que la barre latérale : n'affiche que ce que l'utilisateur peut ouvrir.
 */
export function CommandPalette({ user }: { user: CurrentUser }) {
  const [open, setOpen] = useState(false);
  // Vues enregistrées (US-2.6) : chargées seulement à l'ouverture de la palette.
  const savedViews = useQuery({ ...savedViewsQuery, enabled: open && can(user, "tickets.view") }).data ?? [];
  const router = useRouter();
  const { setTheme } = useTheme();
  const signOut = useSignOut();

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      // `key` est absent des événements synthétiques (remplissage automatique de Chrome).
      if (event.key?.toLowerCase() === "k" && (event.metaKey || event.ctrlKey)) {
        event.preventDefault();
        setOpen((value) => !value);
      }
    };

    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, []);

  const run = (action: () => void) => {
    setOpen(false);
    action();
  };

  const groups = [...visibleNavigation(user), { label: "Mon compte", items: ACCOUNT_LINKS }];

  return (
    <>
      <Button
        variant="outline"
        className="h-8 w-full justify-start gap-2 text-muted-foreground sm:w-64"
        onClick={() => setOpen(true)}
        aria-keyshortcuts="Control+K Meta+K"
      >
        <SearchIcon />
        <span className="flex-1 text-left">Rechercher…</span>
        <Kbd>Ctrl K</Kbd>
      </Button>

      <CommandDialog
        open={open}
        onOpenChange={setOpen}
        title="Palette de commandes"
        description="Rechercher une page ou une action"
      >
        <Command>
          <CommandInput placeholder="Aller à une page, lancer une action…" />
          <CommandList>
            <CommandEmpty>Aucun résultat.</CommandEmpty>

            {groups.map((group) => (
              <CommandGroup key={group.label} heading={group.label}>
                {group.items.map((item) => (
                  <CommandItem
                    key={item.href}
                    value={`${item.label} ${item.keywords?.join(" ") ?? ""}`}
                    onSelect={() => run(() => router.push(item.href))}
                  >
                    <item.icon />
                    {item.label}
                  </CommandItem>
                ))}
              </CommandGroup>
            ))}

            {savedViews.length > 0 && (
              <CommandGroup heading="Vues enregistrées">
                {savedViews.map((view) => (
                  <CommandItem
                    key={view.id}
                    value={`vue ${view.name}`}
                    onSelect={() => run(() => router.push(savedViewHref(view)))}
                  >
                    <BookmarkIcon />
                    {view.name}
                  </CommandItem>
                ))}
              </CommandGroup>
            )}

            <CommandSeparator />
            <CommandGroup heading="Préférences">
              <CommandItem value="thème clair" onSelect={() => run(() => setTheme("light"))}>
                <SunIcon />
                Thème clair
              </CommandItem>
              <CommandItem value="thème sombre" onSelect={() => run(() => setTheme("dark"))}>
                <MoonIcon />
                Thème sombre
              </CommandItem>
              <CommandItem value="thème système" onSelect={() => run(() => setTheme("system"))}>
                <MonitorIcon />
                Thème du système
              </CommandItem>
            </CommandGroup>

            <CommandSeparator />
            <CommandGroup heading="Session">
              <CommandItem value="se déconnecter déconnexion" onSelect={() => run(signOut)}>
                <LogOutIcon />
                Se déconnecter
              </CommandItem>
            </CommandGroup>
          </CommandList>
        </Command>
      </CommandDialog>
    </>
  );
}
