"use client";

import { SearchIcon } from "lucide-react";
import { useMemo, useState } from "react";

import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { ScrollArea } from "@/components/ui/scroll-area";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { cn } from "@/lib/utils";

import { toggleInSet } from "../model";

export type ChecklistItem = { id: string; label: string; hint?: string; indent?: boolean };

/**
 * Sélection multiple remplacée d'un bloc (l'API synchronise la liste complète en une transaction).
 * Partagée par « Équipes d'une catégorie » et « Catégories d'une équipe » (US-3.1).
 */
export function ChecklistDialog({
  open,
  onOpenChange,
  title,
  description,
  items,
  loading,
  initial,
  emptySelectionHint,
  saving,
  onSave,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description: string;
  items: ChecklistItem[];
  loading: boolean;
  initial: string[];
  /** Ce que signifie « rien de coché » (ex. « ouverte à toutes les équipes »). */
  emptySelectionHint: string;
  saving: boolean;
  onSave: (ids: string[]) => void;
}) {
  const [selected, setSelected] = useState<Set<string>>(() => new Set(initial));
  const [search, setSearch] = useState("");
  const [lastOpen, setLastOpen] = useState(open);

  // Réinitialisation à chaque ouverture, par état dérivé (pas d'effet).
  if (open !== lastOpen) {
    setLastOpen(open);
    if (open) {
      setSelected(new Set(initial));
      setSearch("");
    }
  }

  const visible = useMemo(() => {
    const term = search.trim().toLowerCase();
    return term === "" ? items : items.filter((item) => item.label.toLowerCase().includes(term));
  }, [items, search]);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>

        {items.length > 8 && (
          <div className="relative">
            <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              type="search"
              aria-label="Filtrer la liste"
              placeholder="Filtrer…"
              className="pl-8"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
            />
          </div>
        )}

        <ScrollArea className="h-72 rounded-md border">
          {loading ? (
            <div className="grid gap-2 p-3">
              {Array.from({ length: 5 }, (_, index) => (
                <Skeleton key={index} className="h-8 w-full" />
              ))}
            </div>
          ) : visible.length === 0 ? (
            <p className="p-4 text-sm text-muted-foreground">Aucun élément.</p>
          ) : (
            <ul className="divide-y">
              {visible.map((item) => {
                const id = `check-${item.id}`;

                return (
                  <li key={item.id}>
                    <label
                      htmlFor={id}
                      className={cn(
                        "flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-accent",
                        item.indent && "pl-9",
                      )}
                    >
                      <Checkbox
                        id={id}
                        checked={selected.has(item.id)}
                        onCheckedChange={() => setSelected((current) => toggleInSet(current, item.id))}
                      />
                      <span className="grid min-w-0 flex-1 leading-tight">
                        <span className="truncate text-sm">{item.label}</span>
                        {item.hint && <span className="truncate text-xs text-muted-foreground">{item.hint}</span>}
                      </span>
                    </label>
                  </li>
                );
              })}
            </ul>
          )}
        </ScrollArea>

        <DialogFooter className="items-center sm:justify-between">
          <span className="text-sm text-muted-foreground">
            {selected.size === 0 ? emptySelectionHint : `${selected.size} sélectionné${selected.size > 1 ? "s" : ""}`}
          </span>
          <div className="flex gap-2">
            <Button variant="outline" onClick={() => onOpenChange(false)}>
              Annuler
            </Button>
            <Button onClick={() => onSave([...selected])} disabled={saving}>
              {saving && <Spinner data-icon="inline-start" />}
              Enregistrer
            </Button>
          </div>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
