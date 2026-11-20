"use client";

import { useRouter } from "next/navigation";
import { Fragment, useState } from "react";

import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Kbd } from "@/components/ui/kbd";
import { type CurrentUser, can } from "@/lib/auth/permissions";
import { SHORTCUTS } from "@/lib/keyboard/shortcuts";
import { useShortcuts } from "@/lib/keyboard/use-shortcuts";

const SCOPES = [...new Set(SHORTCUTS.map((shortcut) => shortcut.scope))];

/**
 * Raccourcis globaux (US-2.7) : `N` ouvre un nouveau ticket (si permis), `?` affiche l'aide.
 * Les raccourcis propres à un écran (J/K, /, R) sont déclarés par l'écran lui-même.
 */
export function KeyboardShortcuts({ user }: { user: CurrentUser }) {
  const router = useRouter();
  const [help, setHelp] = useState(false);

  useShortcuts({
    ...(can(user, "tickets.create") && { n: () => router.push("/tickets/nouveau") }),
    "?": () => setHelp(true),
  });

  return (
    <Dialog open={help} onOpenChange={setHelp}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Raccourcis clavier</DialogTitle>
          <DialogDescription>Inactifs pendant la saisie dans un champ.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-4">
          {SCOPES.map((scope) => (
            <section key={scope} aria-labelledby={`shortcuts-${scope}`} className="grid gap-1.5">
              <h3 id={`shortcuts-${scope}`} className="text-xs font-medium text-muted-foreground">
                {scope}
              </h3>
              <dl className="grid gap-1.5">
                {SHORTCUTS.filter((shortcut) => shortcut.scope === scope).map((shortcut) => (
                  <div key={shortcut.label} className="flex items-center justify-between gap-4 text-sm">
                    <dt>{shortcut.label}</dt>
                    <dd className="flex items-center gap-1">
                      {shortcut.keys.map((key, index) => (
                        <Fragment key={key}>
                          {index > 0 && <span className="text-xs text-muted-foreground">+</span>}
                          <Kbd>{key}</Kbd>
                        </Fragment>
                      ))}
                    </dd>
                  </div>
                ))}
              </dl>
            </section>
          ))}
        </div>
      </DialogContent>
    </Dialog>
  );
}
