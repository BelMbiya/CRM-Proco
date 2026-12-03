/**
 * Paramètres SLA côté écran : conversions et contrôles de surface (l'API revalide tout).
 */
export const WEEKDAYS = [
  { key: "1", label: "Lundi" },
  { key: "2", label: "Mardi" },
  { key: "3", label: "Mercredi" },
  { key: "4", label: "Jeudi" },
  { key: "5", label: "Vendredi" },
  { key: "6", label: "Samedi" },
  { key: "7", label: "Dimanche" },
] as const;

export type BusinessHours = Record<string, string[][]>;
export type SlaTargets = Record<string, { first_response: number; resolution: number }>;

const TIME = /^([01]\d|2[0-3]):[0-5]\d$/;
const RECURRING = /^(\d{2})-(\d{2})$/;
const ONE_OFF = /^(\d{4})-(\d{2})-(\d{2})$/;

/** Problème d'une journée (plages invalides, inversées ou qui se chevauchent), ou null. */
export function dayProblem(ranges: string[][]): string | null {
  let previousEnd = "";

  for (const [start = "", end = ""] of ranges) {
    if (!TIME.test(start) || !TIME.test(end)) return "Heures au format HH:MM.";
    if (end <= start) return "La fin doit suivre le début.";
    if (previousEnd && start < previousEnd) return "Les plages se chevauchent.";
    previousEnd = end;
  }

  return null;
}

export function hoursProblem(hours: BusinessHours): string | null {
  const open = WEEKDAYS.some((day) => (hours[day.key] ?? []).length > 0);

  return open ? null : "Au moins un jour doit être ouvert.";
}

/** Jour férié saisi : « JJ/MM » (chaque année) ou « JJ/MM/AAAA » (une fois) → format API. */
export function parseHoliday(input: string): string | null {
  const match = /^(\d{1,2})\/(\d{1,2})(?:\/(\d{4}))?$/.exec(input.trim());
  if (!match) return null;

  const day = match[1]!.padStart(2, "0");
  const month = match[2]!.padStart(2, "0");
  const year = match[3];
  const date = new Date(Date.UTC(year ? Number(year) : 2024, Number(month) - 1, Number(day)));

  if (date.getUTCMonth() !== Number(month) - 1 || date.getUTCDate() !== Number(day)) return null;

  return year ? `${year}-${month}-${day}` : `${month}-${day}`;
}

/** Format API → affichage français. */
export function formatHoliday(value: string): string {
  const oneOff = ONE_OFF.exec(value);
  if (oneOff) return `${oneOff[3]}/${oneOff[2]}/${oneOff[1]}`;

  const recurring = RECURRING.exec(value);
  return recurring ? `${recurring[2]}/${recurring[1]} (chaque année)` : value;
}

/** Minutes ouvrées → heures affichées (pas d'arrondi trompeur : 90 → « 1,5 »). */
export function minutesToHours(minutes: number): string {
  return new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 2 }).format(minutes / 60);
}

export function hoursToMinutes(input: string): number | null {
  const value = Number.parseFloat(input.replace(",", "."));

  return Number.isFinite(value) && value > 0 ? Math.round(value * 60) : null;
}
