import type { CampaignReportData } from "./api";

/**
 * Lecture détaillée d'une question du rapport de campagne — calculs purs, testés sans interface.
 * Le serveur fournit les comptes ; ici on les explique (parts, NPS, médiane, réponse dominante).
 */

export type ReportQuestion = CampaignReportData["questions"][number];
type Distribution = ReportQuestion["distribution"];

export const QUESTION_TYPES: Record<string, string> = {
  single_choice: "Choix unique",
  multiple_choice: "Choix multiple",
  nps: "Note de 0 à 10",
  number: "Nombre",
  short_text: "Réponse libre courte",
  long_text: "Réponse libre",
  date: "Date",
};

/** Part arrondie en pour cent (0 si le total est nul). */
export const share = (part: number, total: number) => (total === 0 ? 0 : Math.round((part / total) * 100));

export type OptionRow = { key: string; label: string; count: number; percent: number; rank: number };

/**
 * Lignes d'une question à choix : part des répondants, rang (ex æquo partagés), triées par nombre
 * décroissant puis ordre du questionnaire. Choix multiple : les parts peuvent dépasser 100 % au total.
 */
export function optionRows(question: Pick<ReportQuestion, "options" | "answered">): OptionRow[] {
  const sorted = question.options
    .map((option, index) => ({ ...option, index }))
    .sort((a, b) => b.count - a.count || a.index - b.index);

  return sorted.map((option) => ({
    key: option.key,
    label: option.label,
    count: option.count,
    percent: share(option.count, question.answered),
    rank: 1 + sorted.filter((other) => other.count > option.count).length,
  }));
}

/** Réponses en tête (ex æquo compris) ; vide si personne n'a répondu. */
export const leaders = (rows: readonly OptionRow[]) => rows.filter((row) => row.rank === 1 && row.count > 0);

export type NpsGroup = {
  key: "detractors" | "passives" | "promoters";
  label: string;
  range: string;
  count: number;
  percent: number;
};

/** NPS : promoteurs (9-10) moins détracteurs (0-6), en points, de -100 à +100. */
export function npsBreakdown(distribution: Distribution): { score: number | null; total: number; groups: NpsGroup[] } {
  const sum = (from: number, to: number) =>
    distribution.filter((row) => row.value >= from && row.value <= to).reduce((total, row) => total + row.count, 0);
  const total = sum(0, 10);
  const detractors = sum(0, 6);
  const passives = sum(7, 8);
  const promoters = sum(9, 10);

  return {
    score: total === 0 ? null : Math.round(((promoters - detractors) / total) * 100),
    total,
    groups: [
      { key: "detractors", label: "Détracteurs", range: "0 à 6", count: detractors, percent: share(detractors, total) },
      { key: "passives", label: "Passifs", range: "7 et 8", count: passives, percent: share(passives, total) },
      { key: "promoters", label: "Promoteurs", range: "9 et 10", count: promoters, percent: share(promoters, total) },
    ],
  };
}

/** Médiane d'une distribution (valeur → nombre), sans déplier les réponses. */
export function median(distribution: Distribution): number | null {
  const sorted = [...distribution].filter((row) => row.count > 0).sort((a, b) => a.value - b.value);
  const total = sorted.reduce((sum, row) => sum + row.count, 0);
  if (total === 0) return null;

  const at = (position: number) => {
    let seen = 0;
    for (const row of sorted) {
      seen += row.count;
      if (seen >= position) return row.value;
    }
    return sorted.at(-1)!.value;
  };

  return total % 2 === 1 ? at((total + 1) / 2) : (at(total / 2) + at(total / 2 + 1)) / 2;
}

const decimal = new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 1 });
const signedFormat = new Intl.NumberFormat("fr-FR", { signDisplay: "exceptZero" });

/** Score signé (+25, −25) avec le vrai signe moins typographique, plus lisible qu'un trait d'union. */
export const signed = (value: number) => signedFormat.format(value).replace("-", "−");

/** Résumé d'une ligne de la liste : la réponse dominante, le score ou la moyenne. */
export function headline(question: ReportQuestion): string {
  if (question.answered === 0) return "Aucune réponse";
  if (question.type === "nps") {
    const nps = npsBreakdown(question.distribution);
    return `NPS ${nps.score === null ? "—" : signed(nps.score)} · moyenne ${decimal.format(question.average ?? 0)}`;
  }
  if (question.options.length > 0) {
    const top = leaders(optionRows(question));
    if (top.length > 1) return `${top.length} réponses à égalité · ${top[0]!.percent} % chacune`;
    return top[0] ? `${top[0].label} · ${top[0].percent} %` : "Aucune réponse";
  }
  if (question.average !== null) return `Moyenne ${decimal.format(question.average)}`;

  return "Réponses libres";
}
