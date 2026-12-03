import type { Content, TableCell } from "pdfmake/interfaces";

import { type PdfContext, base } from "@/features/pv/documents";
import { formatDuration } from "@/lib/format/date";
import type { PdfDefinition } from "@/lib/pdf/pdfmake";

import { OUTCOMES } from "./call";
import { type AgentStatsRow, type CampaignStats, formatRate } from "./stats";

/**
 * Statistiques de campagnes en PDF (US-3.11) : fonction PURE, mêmes données et mêmes définitions que
 * l'écran. A4 portrait, comme les PV : statut et équipe passent sous le nom, les colonnes de chiffres
 * tiennent ainsi dans la largeur utile.
 */

/** Filtres appliqués, en clair (null = non filtré). */
export type StatsPdfScope = { campaign: string | null; team: string | null; agent: string | null; steering: boolean };

const SERIES = { calls: "#93c5fd", completed: "#1d4ed8", track: "#e5e7eb" };
/** Largeur utile d'un A4 portrait (595 pt moins deux marges de 40 pt). */
const CHART = { width: 515, height: 100 };
/** Jusque-là, un tableau reste d'un bloc avec son titre ; au-delà il se poursuit page suivante. */
const MAX_BLOCK_ROWS = 20;
/** Au-delà, les barres deviendraient illisibles : le détail par jour est dans l'export Excel. */
const MAX_CHART_DAYS = 92;

const longDay = new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "long", year: "numeric" });
const shortDay = new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "short" });
const date = (day: string) => new Date(`${day}T12:00:00`);

export function periodText({ from, to }: CampaignStats["period"]): string {
  return from === to
    ? `Le ${longDay.format(date(from))}`
    : `Du ${longDay.format(date(from))} au ${longDay.format(date(to))}`;
}

type Counts = Pick<
  AgentStatsRow,
  "calls" | "reached" | "completed" | "refused" | "callbacks" | "unreached" | "average_duration_seconds"
>;

const COUNT_HEADERS = ["Appels", "Joints", "Aboutis", "Taux", "Refus", "Rappels", "Non joints", "Durée moy."];
const countCells = (row: Counts): string[] => [
  String(row.calls),
  String(row.reached),
  String(row.completed),
  formatRate(row.completed, row.calls),
  String(row.refused),
  String(row.callbacks),
  String(row.unreached),
  row.calls === 0 ? "—" : formatDuration(row.average_duration_seconds),
];

/** Ligne : nom (et précision en petit dessous), puis les chiffres. */
type Line = { name: string; detail?: string; values: string[] };

/** Section titrée : nom à gauche, chiffres alignés à droite ; en-tête répété à chaque page. */
function section(title: string, headers: string[], lines: Line[]): Content {
  const body: TableCell[][] = [
    headers.map((text, index) => ({
      text,
      fontSize: 8,
      bold: true,
      color: "#6b7280",
      alignment: index === 0 ? "left" : "right",
    })),
    ...lines.map(({ name, detail, values }) => [
      { stack: [{ text: name, fontSize: 9 }, ...(detail ? [{ text: detail, fontSize: 7, color: "#6b7280" }] : [])] },
      ...values.map((text): TableCell => ({ text, fontSize: 8.5, alignment: "right", noWrap: true })),
    ]),
  ];

  return {
    unbreakable: lines.length <= MAX_BLOCK_ROWS,
    stack: [
      { text: title, style: "section" },
      {
        table: {
          headerRows: 1,
          dontBreakRows: true,
          widths: headers.map((_, index) => (index === 0 ? "*" : "auto")),
          body,
        },
        layout: "lightHorizontalLines",
      },
    ],
  };
}

/** Indicateurs clés : une cellule par chiffre. */
function tiles(totals: CampaignStats["totals"]): Content {
  const share = (value: number) => `${formatRate(value, totals.calls)} des appels`;
  const items: [string, string, string][] = [
    ["Appels", String(totals.calls), `${totals.campaigns} campagne${totals.campaigns > 1 ? "s" : ""}`],
    ["Joints", String(totals.reached), share(totals.reached)],
    ["Aboutis", String(totals.completed), share(totals.completed)],
    ["Refus", String(totals.refused), share(totals.refused)],
    ["Non joints", String(totals.unreached), share(totals.unreached)],
    [
      "Durée moyenne",
      totals.calls === 0 ? "—" : formatDuration(totals.average_duration_seconds),
      `${formatDuration(totals.talk_seconds)} au total`,
    ],
  ];

  const tile = ([label, value, hint]: [string, string, string]): TableCell => ({
    stack: [
      { text: label, style: "label" },
      { text: value, fontSize: 16, bold: true },
      { text: hint, fontSize: 8, color: "#6b7280" },
    ],
    margin: [4, 4, 4, 4],
  });

  return {
    margin: [0, 12, 0, 0],
    table: {
      widths: ["*", "*", "*"],
      body: [items.slice(0, 3).map(tile), items.slice(3).map(tile)],
    },
    layout: { defaultBorder: true, hLineColor: SERIES.track, vLineColor: SERIES.track } as never,
  };
}

/** Barres par jour : appels, et parmi eux les aboutis (superposés, donc toujours comparables). */
function dailyChart(daily: CampaignStats["daily"]): Content[] {
  if (daily.length < 2 || daily.length > MAX_CHART_DAYS) return [];

  const max = Math.max(1, ...daily.map((item) => item.calls));
  const slot = CHART.width / daily.length;
  const width = Math.max(1, Math.min(28, slot * 0.7));
  const bar = (index: number, value: number, color: string) => ({
    type: "rect" as const,
    x: index * slot + (slot - width) / 2,
    y: CHART.height - (value / max) * CHART.height,
    w: width,
    h: (value / max) * CHART.height,
    color,
  });

  return [
    { text: "Jour par jour", style: "section" },
    {
      text: [
        { text: "■ ", color: SERIES.calls },
        "Appels   ",
        { text: "■ ", color: SERIES.completed },
        `dont aboutis   (maximum : ${max} appel${max > 1 ? "s" : ""} par jour)`,
      ],
      fontSize: 8,
      margin: [0, 0, 0, 4],
    },
    {
      canvas: [
        ...daily.flatMap((item, index) => [
          ...(item.calls > 0 ? [bar(index, item.calls, SERIES.calls)] : []),
          ...(item.completed > 0 ? [bar(index, item.completed, SERIES.completed)] : []),
        ]),
        {
          type: "line",
          x1: 0,
          y1: CHART.height,
          x2: CHART.width,
          y2: CHART.height,
          lineWidth: 0.5,
          lineColor: "#9ca3af",
        },
      ],
    },
    {
      columns: [
        { text: shortDay.format(date(daily[0]!.date)), style: "label" },
        { text: shortDay.format(date(daily[daily.length - 1]!.date)), style: "label", alignment: "right" },
      ],
      margin: [0, 2, 0, 0],
    },
  ];
}

export function statsDocument(data: CampaignStats, scope: StatsPdfScope, ctx: PdfContext): PdfDefinition {
  const title = scope.steering ? "Statistiques des campagnes d'appels" : "Mes statistiques d'appels";
  const { totals } = data;

  const filters = [
    `Campagne : ${scope.campaign ?? "toutes"}`,
    ...(scope.steering ? [`Équipe : ${scope.team ?? "toutes"}`] : []),
    `Agent : ${scope.agent ?? "tous"}`,
  ];

  const content: Content[] = [
    { text: ctx.company, style: "brand" },
    { text: title, style: "title" },
    { text: `${periodText(data.period)}.`, style: "subtitle" },
    { text: filters.join("   ·   "), style: "value" },
    tiles(totals),
    ...dailyChart(data.daily),
    section(
      "Issues des appels",
      ["Issue", "Appels", "Part"],
      OUTCOMES.map((outcome) => ({ label: outcome.label, value: data.outcomes[outcome.value] ?? 0 }))
        .filter(({ value }) => value > 0)
        .sort((a, b) => b.value - a.value)
        .map(({ label, value }) => ({ name: label, values: [String(value), formatRate(value, totals.calls)] })),
    ),
  ];

  if (data.campaigns.length > 0) {
    content.push(
      section(
        "Par campagne",
        ["Campagne", ...COUNT_HEADERS, ...(scope.steering ? ["Liste traitée"] : [])],
        data.campaigns.map((row) => ({
          name: row.name,
          detail: row.status.label,
          values: [
            ...countCells(row),
            ...(scope.steering ? [row.contacts ? `${row.contacts.done}/${row.contacts.total}` : "—"] : []),
          ],
        })),
      ),
    );
  }
  if (scope.steering && data.agents.length > 0) {
    content.push(
      section(
        "Par agent",
        ["Agent", ...COUNT_HEADERS, "Temps total"],
        data.agents.map((row) => ({
          name: row.name,
          detail: row.team?.name ?? "Sans équipe",
          values: [...countCells(row), formatDuration(row.talk_seconds)],
        })),
      ),
    );
  }

  content.push({
    text: "Joints : abouti, refus, rappel ou hors cible. Non joints : pas de réponse, occupé, messagerie. Taux : aboutis sur appels. Durée : temps passé sur la fiche d'appel.",
    style: "muted",
    margin: [0, 12, 0, 0],
  });

  return base(ctx, title, content);
}
