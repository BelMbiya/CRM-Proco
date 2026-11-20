"use client";

import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";

import type { DashboardData } from "../api";
import { niceMax } from "../model";

const WIDTH = 720;
const HEIGHT = 200;
const AXIS = 28; // marge gauche (graduations)
const BOTTOM = 22; // marge basse (dates)
const PLOT_H = HEIGHT - BOTTOM - 8;

const dayFormat = new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "short" });
const fullDay = new Intl.DateTimeFormat("fr-FR", { weekday: "long", day: "numeric", month: "long" });

function label(date: string, format: Intl.DateTimeFormat): string {
  return format.format(new Date(`${date}T12:00:00`));
}

/** Barre à extrémité supérieure arrondie (4 px), ancrée sur la ligne de base. */
function barPath(x: number, y: number, width: number, height: number): string {
  if (height <= 0) return "";
  const r = Math.min(4, width / 2, height);

  return `M${x},${y + height}V${y + r}Q${x},${y} ${x + r},${y}H${x + width - r}Q${x + width},${y} ${x + width},${y + r}V${y + height}Z`;
}

/**
 * Entrées et résolutions par jour (barres groupées, deux séries validées). Survol d'un jour :
 * infobulle avec les deux valeurs. La même donnée existe en tableau (accessibilité).
 */
export function DailyChart({ daily }: { daily: DashboardData["daily"] }) {
  const max = niceMax(Math.max(1, ...daily.flatMap((day) => [day.created, day.resolved])));
  const slot = (WIDTH - AXIS) / Math.max(1, daily.length);
  const bar = Math.max(2, Math.min(12, (slot - 6) / 2));
  const y = (value: number) => 8 + PLOT_H - (value / max) * PLOT_H;
  const labelEvery = Math.ceil(daily.length / 8);

  return (
    <div className="grid gap-3">
      <div className="flex flex-wrap items-center gap-4 text-sm" aria-hidden>
        <span className="flex items-center gap-1.5">
          <span className="size-2.5 rounded-sm bg-series-1" />
          Tickets entrés
        </span>
        <span className="flex items-center gap-1.5">
          <span className="size-2.5 rounded-sm bg-series-2" />
          Tickets résolus
        </span>
      </div>

      <svg
        viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
        className="h-auto w-full"
        role="img"
        aria-label="Tickets entrés et résolus par jour (détail dans le tableau ci-dessous)"
      >
        {[0, max / 2, max].map((tick) => (
          <g key={tick}>
            <line x1={AXIS} x2={WIDTH} y1={y(tick)} y2={y(tick)} className="stroke-border" strokeWidth={1} />
            <text
              x={AXIS - 6}
              y={y(tick) + 4}
              textAnchor="end"
              className="fill-muted-foreground text-[11px] tabular-nums"
            >
              {Number.isInteger(tick) ? tick : ""}
            </text>
          </g>
        ))}

        {daily.map((day, index) => {
          const x0 = AXIS + index * slot + (slot - (bar * 2 + 2)) / 2;

          return (
            <Tooltip key={day.date}>
              <TooltipTrigger asChild>
                <g
                  className="group outline-none"
                  tabIndex={0}
                  aria-label={`${label(day.date, fullDay)} : ${day.created} entrés, ${day.resolved} résolus`}
                >
                  {/* Zone de survol pleine hauteur : plus grande que les barres. */}
                  <rect
                    x={AXIS + index * slot}
                    y={0}
                    width={slot}
                    height={HEIGHT - BOTTOM}
                    className="fill-transparent group-hover:fill-muted/60 group-focus-visible:fill-muted/60"
                  />
                  <path d={barPath(x0, y(day.created), bar, y(0) - y(day.created))} className="fill-series-1" />
                  <path
                    d={barPath(x0 + bar + 2, y(day.resolved), bar, y(0) - y(day.resolved))}
                    className="fill-series-2"
                  />
                </g>
              </TooltipTrigger>
              <TooltipContent>
                <p className="font-medium first-letter:uppercase">{label(day.date, fullDay)}</p>
                <p>
                  {day.created} entré{day.created > 1 ? "s" : ""} · {day.resolved} résolu{day.resolved > 1 ? "s" : ""}
                </p>
              </TooltipContent>
            </Tooltip>
          );
        })}

        {daily.map((day, index) =>
          index % labelEvery === 0 ? (
            <text
              key={day.date}
              x={AXIS + index * slot + slot / 2}
              y={HEIGHT - 6}
              textAnchor="middle"
              className="fill-muted-foreground text-[11px]"
            >
              {label(day.date, dayFormat)}
            </text>
          ) : null,
        )}
      </svg>

      <details className="text-sm">
        <summary className="cursor-pointer text-muted-foreground hover:text-foreground">Afficher les données</summary>
        <table className="mt-2 w-full max-w-md text-left tabular-nums">
          <thead className="text-muted-foreground">
            <tr>
              <th className="py-1 font-medium">Jour</th>
              <th className="py-1 text-right font-medium">Entrés</th>
              <th className="py-1 text-right font-medium">Résolus</th>
            </tr>
          </thead>
          <tbody>
            {daily.map((day) => (
              <tr key={day.date} className="border-t">
                <td className="py-1">{label(day.date, dayFormat)}</td>
                <td className="py-1 text-right">{day.created}</td>
                <td className="py-1 text-right">{day.resolved}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </details>
    </div>
  );
}
