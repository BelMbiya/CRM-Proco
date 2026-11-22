"use client";

import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";

import { niceMax } from "@/lib/charts";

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

/** Deux séries au plus : palette catégorielle validée (ordre fixe, jamais recyclée). */
const TONES = [
  { fill: "fill-series-1", swatch: "bg-series-1" },
  { fill: "fill-series-2", swatch: "bg-series-2" },
] as const;

export type DailySeries<K extends string> = readonly [
  { key: K; label: string; unit: [string, string] },
  { key: K; label: string; unit: [string, string] },
];

/** « 1 résolu » / « 3 résolus » */
function count(value: number, unit: [string, string]): string {
  return `${value} ${value > 1 ? unit[1] : unit[0]}`;
}

/**
 * Deux indicateurs par jour (barres groupées). Survol ou focus d'un jour : infobulle avec les deux
 * valeurs. La même donnée existe en tableau (accessibilité). Partagé par le tableau de bord et
 * l'activité des agents.
 */
export function DailyBarsChart<K extends string>({
  daily,
  series,
  label: chartLabel,
}: {
  daily: ReadonlyArray<{ date: string } & Record<K, number>>;
  series: DailySeries<K>;
  label: string;
}) {
  const [a, b] = series;
  const max = niceMax(Math.max(1, ...daily.flatMap((day) => [day[a.key], day[b.key]])));
  const slot = (WIDTH - AXIS) / Math.max(1, daily.length);
  const bar = Math.max(2, Math.min(12, (slot - 6) / 2));
  const y = (value: number) => 8 + PLOT_H - (value / max) * PLOT_H;
  const labelEvery = Math.ceil(daily.length / 8);

  return (
    <div className="grid gap-3">
      <div className="flex flex-wrap items-center gap-4 text-sm" aria-hidden>
        {series.map((serie, index) => (
          <span key={serie.key} className="flex items-center gap-1.5">
            <span className={`size-2.5 rounded-sm ${TONES[index]?.swatch ?? ""}`} />
            {serie.label}
          </span>
        ))}
      </div>

      <svg
        viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
        className="h-auto w-full"
        role="img"
        aria-label={`${chartLabel} (détail dans le tableau ci-dessous)`}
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
                  aria-label={`${label(day.date, fullDay)} : ${count(day[a.key], a.unit)}, ${count(day[b.key], b.unit)}`}
                >
                  {/* Zone de survol pleine hauteur : plus grande que les barres. */}
                  <rect
                    x={AXIS + index * slot}
                    y={0}
                    width={slot}
                    height={HEIGHT - BOTTOM}
                    className="fill-transparent group-hover:fill-muted/60 group-focus-visible:fill-muted/60"
                  />
                  <path d={barPath(x0, y(day[a.key]), bar, y(0) - y(day[a.key]))} className={TONES[0].fill} />
                  <path d={barPath(x0 + bar + 2, y(day[b.key]), bar, y(0) - y(day[b.key]))} className={TONES[1].fill} />
                </g>
              </TooltipTrigger>
              <TooltipContent>
                <p className="font-medium first-letter:uppercase">{label(day.date, fullDay)}</p>
                <p>
                  {count(day[a.key], a.unit)} · {count(day[b.key], b.unit)}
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
              <th className="py-1 text-right font-medium">{a.label}</th>
              <th className="py-1 text-right font-medium">{b.label}</th>
            </tr>
          </thead>
          <tbody>
            {daily.map((day) => (
              <tr key={day.date} className="border-t">
                <td className="py-1">{label(day.date, dayFormat)}</td>
                <td className="py-1 text-right">{day[a.key]}</td>
                <td className="py-1 text-right">{day[b.key]}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </details>
    </div>
  );
}
