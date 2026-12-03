"use client";

import { SearchIcon, XIcon } from "lucide-react";
import { useEffect, useState } from "react";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";

import {
  DEFAULT_FILTERS,
  USER_ROLES,
  USER_STATUSES,
  type UserFilters,
  type UserRoleFilter,
  type UserStatusFilter,
} from "../filters";
import { STATUS_LABELS, roleName } from "../model";

const ALL = "all";
const SEARCH_DELAY_MS = 300;

/**
 * Recherche avec délai (300 ms) : une requête quand l'agent marque une pause, pas une par frappe.
 */
function SearchField({ value, onChange }: { value: string; onChange: (value: string) => void }) {
  const [draft, setDraft] = useState(value);
  const [lastValue, setLastValue] = useState(value);

  // Resynchronisation uniquement si la valeur change de l'extérieur (retour arrière, réinitialisation) :
  // le champ n'est jamais remonté pendant la frappe (le focus et le curseur sont conservés).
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
        type="search"
        aria-label="Rechercher un utilisateur"
        placeholder="Nom, e-mail ou identifiant"
        className="pl-8"
        value={draft}
        maxLength={100}
        onChange={(event) => setDraft(event.target.value)}
      />
    </div>
  );
}

export function UsersToolbar({
  filters,
  onChange,
}: {
  filters: UserFilters;
  onChange: (patch: Partial<UserFilters>) => void;
}) {
  const filtered = filters.search !== "" || filters.role !== null || filters.status !== null;

  return (
    <div className="flex flex-wrap items-center gap-2">
      <SearchField value={filters.search} onChange={(search) => onChange({ search })} />

      <Select
        value={filters.role ?? ALL}
        onValueChange={(value) => onChange({ role: value === ALL ? null : (value as UserRoleFilter) })}
      >
        <SelectTrigger className="w-44" aria-label="Filtrer par rôle">
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={ALL}>Tous les rôles</SelectItem>
          {USER_ROLES.map((role) => (
            <SelectItem key={role} value={role}>
              {roleName(role)}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      <Select
        value={filters.status ?? ALL}
        onValueChange={(value) => onChange({ status: value === ALL ? null : (value as UserStatusFilter) })}
      >
        <SelectTrigger className="w-52" aria-label="Filtrer par statut">
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={ALL}>Tous les statuts</SelectItem>
          {USER_STATUSES.map((status) => (
            <SelectItem key={status} value={status}>
              {STATUS_LABELS[status]}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      {filtered && (
        <Button
          variant="ghost"
          onClick={() => onChange({ search: "", role: DEFAULT_FILTERS.role, status: DEFAULT_FILTERS.status })}
        >
          <XIcon data-icon="inline-start" />
          Réinitialiser
        </Button>
      )}
    </div>
  );
}
