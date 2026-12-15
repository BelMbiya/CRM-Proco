"use client";

import { useId, useMemo, useState } from "react";

import { niceMax } from "@/lib/charts";

import { ChartDataDialog } from "./chart-data-dialog";

const WIDTH = 720;
const HEIGHT = 190;
const AXIS = 58; // marge gauche : graduations jusqu'à « 10 000 ms » sans troncature
const BOTTOM = 22; // marge basse (heures / jours)
const TOP = 10;
const PLOT_H = HEIGHT - BOTTOM - TOP;
const TOOLTIP_W = 168;

/** Deux séries au plus : palette catégorielle validée (ordre fixe, jamais recyclée). */
const TONES = [
  { stroke: "stroke-series-1", fill: "fill-series-1", swatch: "bg-series-1" },
  { stroke: "stroke-series-2", fill: "fill-series-2", swatch: "bg-series-2" },
] as const;

export type TimeSeries<K extends string> = {
  key: K;
  label: string;
  format: (value: number) => string;
  /** Valeurs entières (comptages) : aucune graduation fractionnaire (« 0,5 requête »). */
  integer?: boolean;
};

/** Ligne de repère horizontale (objectif, seuil), en pointillés ; `series` : la série qu'elle juge. */
export type Reference<K extends string = string> = { value: number; label: string; series?: K };

type Point<K extends string> = { t: string } & Record<K, number | null>;

const hourFormat = new Intl.DateTimeFormat("fr-FR", { hour: "2-digit", minute: "2-digit" });
const dayFormat = new Intl.DateTimeFormat("fr-FR", { weekday: "short", day: "numeric" });
const fullFormat = new Intl.DateTimeFormat("fr-FR", {
  weekday: "long",
  day: "numeric",
  month: "long",
  hour: "2-digit",
  minute: "2-digit",
});

/** Tracé d'une série : les valeurs absentes (null) coupent la ligne au lieu de la ramener à zéro. */
function linePath(values: (number | null)[], x: (index: number) => number, y: (value: number) => number): string {
  let path = "";
  let drawing = false;

  values.forEach((value, index) => {
    if (value === null) {
      drawing = false;
      return;
    }
    path += `${drawing ? "L" : "M"}${x(index).toFixed(1)},${y(value).toFixed(1)}`;
    drawing = true;
  });

  return path;
}

/**
 * Courbe temporelle (une ou deux séries de même unité, un seul axe). Survol ou flèches du clavier :
 * réticule et infobulle. La même donnée existe en tableau (accessibilité).
 */
export function TimeSeriesChart<K extends string>({
  points,
  series,
  label: chartLabel,
  daily = false,
  reference,
  explanation,
}: {
  points: ReadonlyArray<Point<K>>;
  series: readonly [TimeSeries<K>] | readonly [TimeSeries<K>, TimeSeries<K>];
  label: string;
  /** Pas d'une heure ou plus : graduations en jours plutôt qu'en heures. */
  daily?: boolean;
  reference?: Reference<K>;
  /** Comment lire l'indicateur : repris dans la fenêtre « Données détaillées ». */
  explanation?: React.ReactNode;
}) {
  const titleId = useId();
  const rows = useMemo(
    () =>
      points.map((point) => ({
        id: point.t,
        period: fullFormat.format(new Date(point.t)),
        values: Object.fromEntries(series.map((serie) => [serie.key, point[serie.key]])),
      })),
    [points, series],
  );
  const [active, setActive] = useState<number | null>(null);

  const values: (number | null)[][] = series.map((serie) => points.map((point): number | null => point[serie.key]));
  const max = niceMax(
    Math.max(1, reference?.value ?? 0, ...values.flat().filter((value): value is number => value !== null)),
  );
  // Comptages : pas de graduation intermédiaire non entière (sinon « 0 / 1 / 1 » une fois arrondi).
  const ticks = series[0].integer && !Number.isInteger(max / 2) ? [0, max] : [0, max / 2, max];
  // Point sans voisin : un segment de longueur nulle ne se voit pas, on le marque d'un point.
  const isolated = values.map((serie) =>
    serie.map(
      (value, index) => value !== null && (serie[index - 1] ?? null) === null && (serie[index + 1] ?? null) === null,
    ),
  );
  const span = WIDTH - AXIS - 8;
  const x = (index: number) => AXIS + (points.length <= 1 ? span / 2 : (index / (points.length - 1)) * span);
  const y = (value: number) => TOP + PLOT_H - (value / max) * PLOT_H;
  const tickEvery = Math.max(1, Math.ceil(points.length / 7));
  const tickFormat = daily ? dayFormat : hourFormat;

  const pick = (clientX: number, rect: DOMRect) => {
    const ratio = ((clientX - rect.left) / rect.width) * WIDTH;
    const index = Math.round(((ratio - AXIS) / span) * (points.length - 1));
    setActive(Math.min(points.length - 1, Math.max(0, index)));
  };

  const current = active === null ? null : points[active];
  const tooltipX = active === null ? 0 : Math.min(Math.max(x(active) - TOOLTIP_W / 2, AXIS), WIDTH - TOOLTIP_W);

  return (
    <div className="grid gap-3">
      {series.length > 1 && (
        <div className="flex flex-wrap items-center gap-4 text-sm" aria-hidden>
          {series.map((serie, index) => (
            <span key={serie.key} className="flex items-center gap-1.5">
              <span className={`h-0.5 w-3 rounded-full ${TONES[index]?.swatch ?? ""}`} />
              {serie.label}
            </span>
          ))}
        </div>
      )}

      <svg
        viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
        className="h-auto w-full touch-none rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring"
        role="img"
        aria-labelledby={titleId}
        tabIndex={0}
        onPointerMove={(event) => pick(event.clientX, event.currentTarget.getBoundingClientRect())}
        onPointerLeave={() => setActive(null)}
        onBlur={() => setActive(null)}
        onKeyDown={(event) => {
          if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
          event.preventDefault();
          const step = event.key === "ArrowLeft" ? -1 : 1;
          setActive((index) =>
            Math.min(points.length - 1, Math.max(0, (index ?? points.length - 1) + (index === null ? 0 : step))),
          );
        }}
      >
        <title
          id={titleId}
        >{`${chartLabel} (détail dans le tableau ci-dessous ; flèches gauche et droite pour parcourir)`}</title>

        {ticks.map((tick) => (
          <g key={tick}>
            <line x1={AXIS} x2={WIDTH - 8} y1={y(tick)} y2={y(tick)} className="stroke-border" strokeWidth={1} />
            <text
              x={AXIS - 6}
              y={y(tick) + 4}
              textAnchor="end"
              className="fill-muted-foreground text-[11px] tabular-nums"
            >
              {series[0].format(tick)}
            </text>
          </g>
        ))}

        {points.map((point, index) =>
          index % tickEvery === 0 ? (
            <text
              key={point.t}
              x={x(index)}
              y={HEIGHT - 6}
              textAnchor="middle"
              className="fill-muted-foreground text-[11px]"
            >
              {tickFormat.format(new Date(point.t))}
            </text>
          ) : null,
        )}

        {reference && (
          <g>
            <line
              x1={AXIS}
              x2={WIDTH - 8}
              y1={y(reference.value)}
              y2={y(reference.value)}
              className="stroke-muted-foreground"
              strokeWidth={1}
              strokeDasharray="4 4"
            />
            <text
              x={AXIS + 6}
              y={y(reference.value) - 5}
              textAnchor="start"
              className="fill-muted-foreground text-[11px]"
            >
              {reference.label}
            </text>
          </g>
        )}

        {series.map((serie, index) =>
          (values[index] ?? []).map((value, point) =>
            value !== null && isolated[index]?.[point] ? (
              <circle
                key={`${serie.key}-${point}`}
                cx={x(point)}
                cy={y(value)}
                r={2.5}
                className={TONES[index]?.fill ?? ""}
              />
            ) : null,
          ),
        )}

        {series.map((serie, index) => (
          <path
            key={serie.key}
            d={linePath(values[index] ?? [], x, y)}
            className={`${TONES[index]?.stroke ?? ""} fill-none`}
            strokeWidth={2}
            strokeLinejoin="round"
            strokeLinecap="round"
          />
        ))}

        {current && active !== null && (
          <g pointerEvents="none">
            <line
              x1={x(active)}
              x2={x(active)}
              y1={TOP}
              y2={TOP + PLOT_H}
              className="stroke-muted-foreground/50"
              strokeWidth={1}
            />
            {series.map((serie, index) => {
              const value = current[serie.key];
              return value === null ? null : (
                <circle
                  key={serie.key}
                  cx={x(active)}
                  cy={y(value)}
                  r={4}
                  className={`${TONES[index]?.fill ?? ""} stroke-card`}
                  strokeWidth={2}
                />
              );
            })}
            <g transform={`translate(${tooltipX}, ${TOP})`}>
              <rect width={TOOLTIP_W} height={22 + series.length * 18} rx={6} className="fill-popover stroke-border" />
              <text x={10} y={16} className="fill-popover-foreground text-[11px] font-medium">
                {fullFormat.format(new Date(current.t))}
              </text>
              {series.map((serie, index) => {
                const value = current[serie.key];
                return (
                  <text
                    key={serie.key}
                    x={10}
                    y={34 + index * 18}
                    className="fill-popover-foreground text-[12px] tabular-nums"
                  >
                    {`${serie.label} : ${value === null ? "—" : serie.format(value)}`}
                  </text>
                );
              })}
            </g>
          </g>
        )}
      </svg>

      <ChartDataDialog
        title={chartLabel}
        explanation={explanation}
        periodLabel="Période"
        columns={series}
        rows={rows}
        reference={
          reference?.series ? { key: reference.series, value: reference.value, label: reference.label } : undefined
        }
      />
    </div>
  );
}
