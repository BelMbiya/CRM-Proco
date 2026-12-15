/**
 * Données d'un graphique présentées en détail (fenêtre « Données détaillées ») — calculs purs,
 * testés sans interface : statistiques par série, tri, tranches vides, dépassement d'objectif, CSV.
 */

export type DataColumn = {
  key: string;
  label: string;
  format: (value: number) => string;
  /** Comptage : un total a du sens (requêtes, erreurs) ; pas pour une latence. */
  integer?: boolean;
};

export type DataRow = { id: string; period: string; values: Record<string, number | null> };

export type ColumnStats = {
  /** Tranches où la série a une valeur. */
  measured: number;
  total: number;
  average: number | null;
  peak: { value: number; period: string } | null;
  low: { value: number; period: string } | null;
};

export function columnStats(rows: readonly DataRow[], key: string): ColumnStats {
  let measured = 0;
  let total = 0;
  let peak: ColumnStats["peak"] = null;
  let low: ColumnStats["low"] = null;

  for (const row of rows) {
    const value = row.values[key];
    if (value === null || value === undefined) continue;
    measured += 1;
    total += value;
    if (peak === null || value > peak.value) peak = { value, period: row.period };
    if (low === null || value < low.value) low = { value, period: row.period };
  }

  return { measured, total, average: measured === 0 ? null : total / measured, peak, low };
}

/** Tranche sans activité : aucune valeur, ou uniquement des zéros. */
export const isEmptyRow = (row: DataRow, keys: readonly string[]) =>
  keys.every((key) => row.values[key] === null || row.values[key] === undefined || row.values[key] === 0);

/** Tranches au-dessus d'un seuil (objectif) pour une série. */
export const above = (rows: readonly DataRow[], key: string, threshold: number) =>
  rows.filter((row) => (row.values[key] ?? -Infinity) > threshold).length;

export type RowSort = { by: "period" | string; direction: "asc" | "desc" };

/** Tri stable : par période (ordre d'origine) ou par valeur d'une série (absences en dernier). */
export function sortRows(rows: readonly DataRow[], sort: RowSort): DataRow[] {
  const indexed = rows.map((row, index) => ({ row, index }));
  const sign = sort.direction === "asc" ? 1 : -1;

  indexed.sort((a, b) => {
    if (sort.by === "period") return (a.index - b.index) * sign;
    const left = a.row.values[sort.by] ?? null;
    const right = b.row.values[sort.by] ?? null;
    if (left === null && right === null) return a.index - b.index;
    if (left === null) return 1;
    if (right === null) return -1;
    return (left - right) * sign || a.index - b.index;
  });

  return indexed.map((item) => item.row);
}

/** Cellule CSV sûre : guillemets doublés, et neutralisation des formules (=, +, -, @) à l'ouverture dans Excel. */
function cell(value: string): string {
  const safe = /^[=+\-@\t\r]/.test(value) ? `'${value}` : value;
  return /[";\n]/.test(safe) ? `"${safe.replaceAll('"', '""')}"` : safe;
}

const BOM = String.fromCharCode(0xfeff);

/** CSV au format français (séparateur « ; », virgule décimale), valeurs brutes non arrondies à l'affichage. */
export function toCsv(columns: readonly DataColumn[], rows: readonly DataRow[], periodLabel: string): string {
  const decimal = (value: number) => String(Math.round(value * 100) / 100).replace(".", ",");
  const lines = [
    [periodLabel, ...columns.map((column) => column.label)].map(cell).join(";"),
    ...rows.map((row) =>
      [
        row.period,
        ...columns.map((column) => {
          const value = row.values[column.key];
          return value === null || value === undefined ? "" : decimal(value);
        }),
      ]
        .map(cell)
        .join(";"),
    ),
  ];

  // BOM : Excel reconnaît l'UTF-8 (accents des dates).
  return `${BOM}${lines.join("\r\n")}\r\n`;
}
