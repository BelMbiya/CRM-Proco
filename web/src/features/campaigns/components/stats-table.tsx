"use client";

import { ArrowDownIcon, ArrowUpIcon } from "lucide-react";
import { type ReactNode, useMemo, useState } from "react";

import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { cn } from "@/lib/utils";

import { sortStats } from "../stats";

export type StatsColumn<Row> = {
  key: string;
  label: string;
  hint: string;
  value: (row: Row) => number | null;
  /** Texte affiché (défaut : la valeur ; « — » quand elle manque). */
  render?: (row: Row) => ReactNode;
};

/** Tableau de statistiques trié au clic sur l'en-tête (aria-sort) ; première colonne : le nom. */
export function StatsTable<Row extends { id: string; name: string }>({
  rows,
  nameLabel,
  columns,
  renderName,
}: {
  rows: readonly Row[];
  nameLabel: string;
  columns: readonly StatsColumn<Row>[];
  renderName: (row: Row) => ReactNode;
}) {
  const [sort, setSort] = useState<{ key: string; direction: "asc" | "desc" }>({ key: "calls", direction: "desc" });
  const column = columns.find((item) => item.key === sort.key) ?? null;
  const sorted = useMemo(() => sortStats(rows, column?.value ?? null, sort.direction), [rows, column, sort.direction]);

  const header = (key: string, label: string, hint?: string) => {
    const active = sort.key === key;
    const Icon = sort.direction === "asc" ? ArrowUpIcon : ArrowDownIcon;

    return (
      <TableHead
        key={key}
        className={key === "name" ? "min-w-56" : "text-right [&>button]:ml-auto"}
        aria-sort={active ? (sort.direction === "asc" ? "ascending" : "descending") : "none"}
      >
        <button
          type="button"
          title={hint}
          onClick={() =>
            setSort((current) =>
              current.key === key
                ? { key, direction: current.direction === "desc" ? "asc" : "desc" }
                : { key, direction: key === "name" ? "asc" : "desc" },
            )
          }
          className={cn(
            "inline-flex items-center gap-1 rounded-sm outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring",
            active && "text-foreground",
          )}
        >
          {label}
          <Icon className={cn("size-3.5", !active && "invisible")} aria-hidden />
        </button>
      </TableHead>
    );
  };

  return (
    <div className="overflow-x-auto rounded-lg border bg-card">
      <Table>
        <TableHeader>
          <TableRow className="hover:bg-transparent">
            {header("name", nameLabel)}
            {columns.map((item) => header(item.key, item.label, item.hint))}
          </TableRow>
        </TableHeader>
        <TableBody>
          {sorted.map((row) => (
            <TableRow key={row.id}>
              <TableCell>{renderName(row)}</TableCell>
              {columns.map((item) => {
                const value = item.value(row);

                return (
                  <TableCell
                    key={item.key}
                    className={cn("text-right tabular-nums", !value && "text-muted-foreground")}
                  >
                    {value === null ? "—" : (item.render?.(row) ?? value)}
                  </TableCell>
                );
              })}
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </div>
  );
}
