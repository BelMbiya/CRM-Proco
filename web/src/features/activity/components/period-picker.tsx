"use client";

import { useState } from "react";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { cn } from "@/lib/utils";

import { ACTIVITY_PERIODS, type ActivityFilters, parseActivityFilters, toActivitySearchParams } from "../model";

/**
 * Préréglages (aujourd'hui, hier, 7 jours, mois…) + plage libre. La plage n'est appliquée que
 * si elle est cohérente (même validation que l'URL) : jamais d'erreur 422 côté écran.
 */
export function PeriodPicker({
  filters,
  onChange,
}: {
  filters: ActivityFilters;
  onChange: (patch: Partial<ActivityFilters>) => void;
}) {
  const [custom, setCustom] = useState(filters.period === "perso");
  const [from, setFrom] = useState(filters.from ?? "");
  const [to, setTo] = useState(filters.to ?? "");

  // Validation par l'aller-retour URL : une plage refusée retombe sur « aujourd'hui ».
  const candidate = { ...filters, period: "perso" as const, from, to };
  const valid = parseActivityFilters(toActivitySearchParams(candidate)).period === "perso";

  return (
    <div className="flex flex-wrap items-center gap-2">
      <div role="radiogroup" aria-label="Période" className="inline-flex flex-wrap rounded-md border p-0.5">
        {ACTIVITY_PERIODS.map((period) => {
          const checked = period.id === "perso" ? custom : !custom && filters.period === period.id;

          return (
            <button
              key={period.id}
              type="button"
              role="radio"
              aria-checked={checked}
              onClick={() => {
                if (period.id === "perso") {
                  setCustom(true);
                  return;
                }
                setCustom(false);
                onChange({ period: period.id, from: null, to: null });
              }}
              className={cn(
                "h-8 rounded-sm px-3 text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
                checked ? "bg-secondary font-medium" : "text-muted-foreground hover:text-foreground",
              )}
            >
              {period.label}
            </button>
          );
        })}
      </div>

      {custom && (
        <form
          className="flex flex-wrap items-end gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            if (valid) onChange({ period: "perso", from, to });
          }}
        >
          <div className="grid gap-1">
            <Label htmlFor="activity-from" className="text-xs text-muted-foreground">
              Du
            </Label>
            <Input
              id="activity-from"
              type="date"
              className="h-8 w-40"
              value={from}
              max={to || undefined}
              onChange={(e) => setFrom(e.target.value)}
            />
          </div>
          <div className="grid gap-1">
            <Label htmlFor="activity-to" className="text-xs text-muted-foreground">
              Au
            </Label>
            <Input
              id="activity-to"
              type="date"
              className="h-8 w-40"
              value={to}
              min={from || undefined}
              onChange={(e) => setTo(e.target.value)}
            />
          </div>
          <Button type="submit" size="sm" disabled={!valid}>
            Appliquer
          </Button>
          {from && to && !valid && (
            <p className="basis-full text-xs text-destructive" role="alert">
              Plage invalide : la fin doit suivre le début, sur un an au plus.
            </p>
          )}
        </form>
      )}
    </div>
  );
}
