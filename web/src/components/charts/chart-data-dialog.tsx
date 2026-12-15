"use client";

import { ArrowDownIcon, ArrowUpIcon, DownloadIcon, TableIcon, TargetIcon, TrendingUpIcon } from "lucide-react";
import { useMemo, useState } from "react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import { saveBlob } from "@/lib/api/download";
import { cn } from "@/lib/utils";

import {
  above,
  columnStats,
  type DataColumn,
  type DataRow,
  isEmptyRow,
  type RowSort,
  sortRows,
  toCsv,
} from "./chart-data";

export type { DataColumn, DataRow } from "./chart-data";

/** Seuil à surveiller (objectif) sur une série : dépassements comptés et signalés ligne par ligne. */
export type DataReference = { key: string; value: number; label: string };

const number = new Intl.NumberFormat("fr-FR");

function slug(text: string): string {
  return (
    text
      .normalize("NFD")
      .replace(/\p{Diacritic}/gu, "")
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, "-")
      .replace(/^-|-$/g, "") || "donnees"
  );
}

function StatBlock({
  column,
  rows,
  periods,
  reference,
}: {
  column: DataColumn;
  rows: readonly DataRow[];
  periods: number;
  reference?: DataReference;
}) {
  const stats = columnStats(rows, column.key);
  const over = reference?.key === column.key ? above(rows, column.key, reference.value) : null;

  return (
    <section className="grid content-start gap-2 rounded-lg border p-3" aria-label={column.label}>
      <h3 className="text-sm font-medium">{column.label}</h3>
      {stats.measured === 0 ? (
        <p className="text-sm text-muted-foreground">Aucune mesure sur la période.</p>
      ) : (
        <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
          {column.integer ? (
            <div>
              <dt className="text-xs text-muted-foreground">Total</dt>
              <dd className="font-medium tabular-nums">{column.format(stats.total)}</dd>
            </div>
          ) : (
            <div>
              <dt className="text-xs text-muted-foreground">Plus bas</dt>
              <dd className="font-medium tabular-nums">{stats.low && column.format(stats.low.value)}</dd>
            </div>
          )}
          <div>
            <dt className="text-xs text-muted-foreground">Moyenne par tranche</dt>
            <dd className="font-medium tabular-nums">{stats.average !== null && column.format(stats.average)}</dd>
          </div>
          <div className="col-span-2">
            <dt className="text-xs text-muted-foreground">Pic</dt>
            <dd className="tabular-nums">
              <span className="font-medium">{stats.peak && column.format(stats.peak.value)}</span>
              <span className="text-muted-foreground"> · {stats.peak?.period}</span>
            </dd>
          </div>
          <div className="col-span-2 text-xs text-muted-foreground">
            Mesuré sur {number.format(stats.measured)} tranche{stats.measured > 1 ? "s" : ""} sur{" "}
            {number.format(periods)}.
          </div>
          {over !== null && reference && (
            <div className="col-span-2 flex items-start gap-2 rounded-md bg-muted/60 p-2 text-xs">
              <TargetIcon className="mt-0.5 size-3.5 shrink-0" aria-hidden />
              <span>
                {over === 0
                  ? `Toujours dans l'objectif (${reference.label.toLowerCase()}).`
                  : `${number.format(over)} tranche${over > 1 ? "s" : ""} au-dessus de l'objectif (${reference.label.toLowerCase()}), soit ${Math.round((over / stats.measured) * 100)} % des tranches mesurées.`}
              </span>
            </div>
          )}
        </dl>
      )}
    </section>
  );
}

/**
 * « Données détaillées » d'un graphique, dans une fenêtre : comment lire l'indicateur, chiffres
 * clés par série (total, moyenne, pic et quand), objectif, puis le tableau complet — triable,
 * sans les tranches vides si on le souhaite, exportable en CSV. Remplace le tableau replié sous le
 * graphique : même donnée, lisible et expliquée.
 */
export function ChartDataDialog({
  title,
  explanation,
  periodLabel,
  columns,
  rows,
  reference,
}: {
  title: string;
  /** Comment lire l'indicateur, en une ou deux phrases. */
  explanation?: React.ReactNode;
  periodLabel: string;
  columns: readonly DataColumn[];
  rows: readonly DataRow[];
  reference?: DataReference;
}) {
  const keys = useMemo(() => columns.map((column) => column.key), [columns]);
  const emptyCount = useMemo(() => rows.filter((row) => isEmptyRow(row, keys)).length, [rows, keys]);
  const [hideEmpty, setHideEmpty] = useState(true);
  const [sort, setSort] = useState<RowSort>({ by: "period", direction: "desc" });

  const peaks = useMemo(
    () => new Map(columns.map((column) => [column.key, columnStats(rows, column.key).peak?.value ?? null])),
    [columns, rows],
  );
  const shown = useMemo(() => {
    const kept = hideEmpty ? rows.filter((row) => !isEmptyRow(row, keys)) : rows;
    return sortRows(kept, sort);
  }, [rows, keys, hideEmpty, sort]);

  const toggleSort = (by: string) =>
    setSort((current) =>
      current.by === by ? { by, direction: current.direction === "desc" ? "asc" : "desc" } : { by, direction: "desc" },
    );
  const sortIcon = (by: string) =>
    sort.by !== by ? null : sort.direction === "desc" ? (
      <ArrowDownIcon className="size-3" aria-hidden />
    ) : (
      <ArrowUpIcon className="size-3" aria-hidden />
    );
  const ariaSort = (by: string) =>
    sort.by !== by ? undefined : sort.direction === "desc" ? ("descending" as const) : ("ascending" as const);

  return (
    <Dialog>
      <DialogTrigger asChild>
        <Button variant="ghost" size="sm" className="-ml-2 w-fit text-muted-foreground">
          <TableIcon data-icon="inline-start" />
          Données détaillées
        </Button>
      </DialogTrigger>
      <DialogContent className="flex h-[min(48rem,90dvh)] flex-col gap-4 sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription asChild>
            <div className="grid gap-1">{explanation && <p>{explanation}</p>}</div>
          </DialogDescription>
        </DialogHeader>

        <div className={cn("grid gap-3", columns.length > 1 && "sm:grid-cols-2")}>
          {columns.map((column) => (
            <StatBlock key={column.key} column={column} rows={rows} periods={rows.length} reference={reference} />
          ))}
        </div>

        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <Checkbox
              id={`hide-empty-${slug(title)}`}
              checked={hideEmpty}
              onCheckedChange={(checked) => setHideEmpty(checked === true)}
            />
            <Label htmlFor={`hide-empty-${slug(title)}`} className="text-sm font-normal">
              Masquer les tranches sans activité ({number.format(emptyCount)})
            </Label>
          </div>
          <Button
            variant="outline"
            size="sm"
            onClick={() =>
              saveBlob(
                new Blob([toCsv(columns, shown, periodLabel)], { type: "text/csv;charset=utf-8" }),
                `${slug(title)}.csv`,
              )
            }
          >
            <DownloadIcon data-icon="inline-start" />
            Exporter (CSV)
          </Button>
        </div>

        <div className="min-h-0 flex-1 overflow-y-auto rounded-md border">
          {shown.length === 0 ? (
            <p className="p-6 text-center text-sm text-muted-foreground">
              Aucune activité sur la période. Décochez « Masquer les tranches sans activité » pour tout voir.
            </p>
          ) : (
            <table className="w-full text-left text-sm tabular-nums">
              <caption className="sr-only">{title}, une ligne par tranche</caption>
              <thead className="sticky top-0 z-10 bg-muted text-muted-foreground">
                <tr>
                  <th scope="col" className="px-3 py-2 font-medium" aria-sort={ariaSort("period")}>
                    <button
                      type="button"
                      className="flex items-center gap-1 hover:text-foreground"
                      onClick={() => toggleSort("period")}
                    >
                      {periodLabel} {sortIcon("period")}
                    </button>
                  </th>
                  {columns.map((column) => (
                    <th
                      key={column.key}
                      scope="col"
                      className="px-3 py-2 text-right font-medium"
                      aria-sort={ariaSort(column.key)}
                    >
                      <button
                        type="button"
                        className="ml-auto flex items-center gap-1 hover:text-foreground"
                        onClick={() => toggleSort(column.key)}
                      >
                        {column.label} {sortIcon(column.key)}
                      </button>
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {shown.map((row) => (
                  <tr key={row.id} className="border-t [contain-intrinsic-size:auto_2.25rem] [content-visibility:auto]">
                    <th scope="row" className="px-3 py-1.5 font-normal">
                      {row.period}
                    </th>
                    {columns.map((column) => {
                      const value = row.values[column.key] ?? null;
                      const isPeak = value !== null && value > 0 && value === peaks.get(column.key);
                      const isOver = reference?.key === column.key && value !== null && value > reference.value;
                      return (
                        <td key={column.key} className="px-3 py-1.5 text-right">
                          <span className="inline-flex items-center justify-end gap-1.5">
                            {isPeak && (
                              <Badge variant="secondary" className="h-5 gap-1 px-1.5 text-[10px]">
                                <TrendingUpIcon className="size-3" aria-hidden />
                                pic
                              </Badge>
                            )}
                            {isOver && (
                              <Badge variant="outline" className="h-5 border-warning px-1.5 text-[10px]">
                                au-dessus de l&apos;objectif
                              </Badge>
                            )}
                            <span className={cn(value === null && "text-muted-foreground")}>
                              {value === null ? "—" : column.format(value)}
                            </span>
                          </span>
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
        <p className="text-xs text-muted-foreground">
          {number.format(shown.length)} ligne{shown.length > 1 ? "s" : ""} affichée{shown.length > 1 ? "s" : ""} sur{" "}
          {number.format(rows.length)}. Cliquez un en-tête pour trier. « — » : pas de mesure.
        </p>
      </DialogContent>
    </Dialog>
  );
}
