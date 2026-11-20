/**
 * Formats de date et de durée en français, partagés par tous les écrans.
 * Les formateurs Intl sont créés une seule fois (coûteux à instancier).
 */
const dateTimeFormat = new Intl.DateTimeFormat("fr-FR", { dateStyle: "medium", timeStyle: "short" });
const shortDateTimeFormat = new Intl.DateTimeFormat("fr-FR", { dateStyle: "short", timeStyle: "short" });
const relativeFormat = new Intl.RelativeTimeFormat("fr-FR", { numeric: "auto", style: "short" });

export function formatDateTime(iso: string): string {
  return dateTimeFormat.format(new Date(iso));
}

export function formatShortDateTime(iso: string): string {
  return shortDateTimeFormat.format(new Date(iso));
}

const STEPS: [limit: number, unit: Intl.RelativeTimeFormatUnit, seconds: number][] = [
  [60, "second", 1],
  [3_600, "minute", 60],
  [86_400, "hour", 3_600],
  [604_800, "day", 86_400],
  [2_629_800, "week", 604_800],
  [31_557_600, "month", 2_629_800],
  [Number.POSITIVE_INFINITY, "year", 31_557_600],
];

/** « il y a 5 min », « hier », « dans 2 j » — relatif à `now` (injectable pour les tests). */
export function formatRelative(iso: string, now: Date = new Date()): string {
  const seconds = Math.round((new Date(iso).getTime() - now.getTime()) / 1000);
  const absolute = Math.abs(seconds);

  if (absolute < 45) return "à l'instant";

  const [, unit, size] = STEPS.find(([limit]) => absolute < limit) ?? STEPS[STEPS.length - 1]!;

  return relativeFormat.format(Math.round(seconds / size), unit);
}

/**
 * Durée lisible et compacte pour le tracking des statuts : « 45 s », « 12 min », « 3 h 05 », « 2 j 4 h ».
 * Deux unités au plus : la précision utile à un superviseur, sans bruit.
 */
export function formatDuration(totalSeconds: number): string {
  const seconds = Math.max(0, Math.floor(totalSeconds));

  if (seconds < 60) return `${seconds} s`;

  const minutes = Math.floor(seconds / 60);
  if (minutes < 60) return `${minutes} min`;

  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours} h ${String(minutes % 60).padStart(2, "0")}`;

  const days = Math.floor(hours / 24);
  const rest = hours % 24;

  return rest === 0 ? `${days} j` : `${days} j ${rest} h`;
}
