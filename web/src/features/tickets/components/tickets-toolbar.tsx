"use client";

import { useQuery } from "@tanstack/react-query";
import { SearchIcon, XIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectSeparator,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { useShortcuts } from "@/lib/keyboard/use-shortcuts";
import { cn } from "@/lib/utils";

import { teamsQuery, ticketCategoriesQuery } from "../api";
import { SavedViewsMenu } from "./saved-views-menu";
import { QUICK_VIEWS, type StatusFilter, type TicketFilters, currentQuickView, hasRefinements } from "../filters";
import { PRIORITY_LABELS, STATUS_LABELS, TICKET_PRIORITIES, TICKET_STATUSES, type TicketPriority } from "../model";

const ALL = "all";
const SEARCH_DELAY_MS = 300;

function SearchField({ value, onChange }: { value: string; onChange: (value: string) => void }) {
  const [draft, setDraft] = useState(value);
  const [lastValue, setLastValue] = useState(value);
  const input = useRef<HTMLInputElement>(null);

  useShortcuts({ "/": () => input.current?.select() });

  if (value !== lastValue) {
    setLastValue(value);
    if (value !== draft) setDraft(value);
  }

  useEffect(() => {
    if (draft === value) return;
    const timer = window.setTimeout(() => onChange(draft), SEARCH_DELAY_MS);

    return () => window.clearTimeout(timer);
  }, [draft, value, onChange]);

  return (
    <div className="relative w-full sm:w-72">
      <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
      <Input
        ref={input}
        type="search"
        aria-keyshortcuts="/"
        aria-label="Rechercher un ticket"
        placeholder="Référence, objet ou téléphone"
        className="pl-8"
        maxLength={200}
        value={draft}
        onChange={(event) => setDraft(event.target.value)}
      />
    </div>
  );
}

/**
 * Vues rapides (onglets) + filtres secondaires. Tout est dans l'URL : la vue se partage par lien.
 */
export function TicketsToolbar({
  filters,
  onChange,
}: {
  filters: TicketFilters;
  onChange: (patch: Partial<TicketFilters>) => void;
}) {
  const categories = useQuery(ticketCategoriesQuery);
  const teams = useQuery(teamsQuery);
  const view = currentQuickView(filters);

  return (
    <div className="grid gap-3">
      <nav aria-label="Vues de la file" className="flex flex-wrap gap-1 border-b">
        {QUICK_VIEWS.map((quick) => (
          <button
            key={quick.id}
            type="button"
            aria-current={view === quick.id ? "page" : undefined}
            onClick={() => onChange(quick.patch)}
            className={cn(
              "-mb-px border-b-2 px-3 py-2 text-sm font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
              view === quick.id
                ? "border-primary text-foreground"
                : "border-transparent text-muted-foreground hover:text-foreground",
            )}
          >
            {quick.label}
          </button>
        ))}
      </nav>

      <div className="flex flex-wrap items-center gap-2">
        <SearchField value={filters.search} onChange={(search) => onChange({ search })} />
        <SavedViewsMenu filters={filters} />

        <Select value={filters.status} onValueChange={(value) => onChange({ status: value as StatusFilter })}>
          <SelectTrigger className="w-48" aria-label="Filtrer par statut">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="open">Tous les ouverts</SelectItem>
            <SelectItem value="all">Tous les statuts</SelectItem>
            <SelectSeparator />
            {TICKET_STATUSES.map((status) => (
              <SelectItem key={status} value={status}>
                {STATUS_LABELS[status]}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>

        <Select
          value={filters.priority ?? ALL}
          onValueChange={(value) => onChange({ priority: value === ALL ? null : (value as TicketPriority) })}
        >
          <SelectTrigger className="w-40" aria-label="Filtrer par priorité">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>Toutes priorités</SelectItem>
            {[...TICKET_PRIORITIES].reverse().map((priority) => (
              <SelectItem key={priority} value={priority}>
                {PRIORITY_LABELS[priority]}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>

        <Select
          value={filters.category ?? ALL}
          onValueChange={(value) => onChange({ category: value === ALL ? null : value })}
        >
          <SelectTrigger className="w-52" aria-label="Filtrer par catégorie">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>Toutes catégories</SelectItem>
            {categories.data?.map((category) => (
              <SelectGroup key={category.id}>
                <SelectSeparator />
                <SelectItem value={category.id} className="font-medium">
                  {category.name}
                </SelectItem>
                {category.children?.map((child) => (
                  <SelectItem key={child.id} value={child.id} className="pl-6">
                    {child.name}
                  </SelectItem>
                ))}
              </SelectGroup>
            ))}
          </SelectContent>
        </Select>

        {(teams.data?.length ?? 0) > 1 && (
          <Select
            value={filters.team ?? ALL}
            onValueChange={(value) => onChange({ team: value === ALL ? null : value })}
          >
            <SelectTrigger className="w-44" aria-label="Filtrer par équipe">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Toutes équipes</SelectItem>
              <SelectGroup>
                <SelectLabel>Équipes</SelectLabel>
                {teams.data?.map((team) => (
                  <SelectItem key={team.id} value={team.id}>
                    {team.name}
                  </SelectItem>
                ))}
              </SelectGroup>
            </SelectContent>
          </Select>
        )}

        {hasRefinements(filters) && (
          <Button
            variant="ghost"
            onClick={() => onChange({ search: "", priority: null, category: null, team: null, customer: null })}
          >
            <XIcon data-icon="inline-start" />
            Réinitialiser
          </Button>
        )}
      </div>
    </div>
  );
}
