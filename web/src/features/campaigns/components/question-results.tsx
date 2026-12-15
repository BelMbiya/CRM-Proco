"use client";

import { ChevronLeftIcon, ChevronRightIcon, ListChecksIcon, MessageSquareTextIcon } from "lucide-react";
import { useState } from "react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { cn } from "@/lib/utils";

import {
  headline,
  leaders,
  median,
  npsBreakdown,
  optionRows,
  QUESTION_TYPES,
  type ReportQuestion,
  share,
  signed,
} from "../question-stats";

const number = new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 1 });
const plural = (count: number, word: string) => `${number.format(count)} ${word}${count > 1 ? "s" : ""}`;

/** Barre horizontale en SVG (attributs de présentation : compatible CSP stricte, sans style inline). */
function Bar({ percent, tone = "fill-series-1" }: { percent: number; tone?: string }) {
  return (
    <svg viewBox="0 0 100 1" preserveAspectRatio="none" className="h-2 w-full overflow-hidden rounded-full" aria-hidden>
      <rect x={0} y={0} width={100} height={1} className="fill-muted" />
      <rect x={0} y={0} width={Math.max(0, Math.min(100, percent))} height={1} className={tone} />
    </svg>
  );
}

function Figure({ label, value, hint }: { label: string; value: React.ReactNode; hint?: string }) {
  // Un libellé de réponse (texte long) ne s'affiche pas en gros comme un chiffre.
  const long = typeof value === "string" && value.length > 14;
  return (
    <div className="grid content-start gap-0.5 rounded-lg border p-3">
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className={cn("font-semibold tabular-nums", long ? "text-sm leading-snug" : "text-lg")}>{value}</dd>
      {hint && <dd className="text-xs text-muted-foreground">{hint}</dd>}
    </div>
  );
}

function ChoiceDetail({ question }: { question: ReportQuestion }) {
  const rows = optionRows(question);
  const multiple = question.type === "multiple_choice";
  const choices = rows.reduce((sum, row) => sum + row.count, 0);
  const top = leaders(rows);
  const unused = rows.filter((row) => row.count === 0).length;

  return (
    <div className="grid gap-4">
      <dl className="grid gap-3 sm:grid-cols-3">
        {top.length > 1 ? (
          <Figure
            label="En tête"
            value={`${top.length} à égalité`}
            hint={`${top[0]!.percent} % des répondants chacune`}
          />
        ) : (
          <Figure
            label="Réponse la plus donnée"
            value={top[0]?.label ?? "—"}
            hint={top[0] ? `${top[0].percent} % des répondants` : undefined}
          />
        )}
        <Figure
          label="Choix proposés"
          value={rows.length}
          hint={unused === 0 ? "Tous choisis au moins une fois" : `${unused} jamais choisi${unused > 1 ? "s" : ""}`}
        />
        {multiple ? (
          <Figure
            label="Choix par répondant"
            value={question.answered === 0 ? "—" : number.format(choices / question.answered)}
            hint="Plusieurs réponses possibles"
          />
        ) : (
          <Figure label="Répondants" value={question.answered} />
        )}
      </dl>
      <table className="w-full text-sm tabular-nums">
        <caption className="sr-only">Répartition des réponses</caption>
        <thead className="text-xs text-muted-foreground">
          <tr>
            <th scope="col" className="w-14 py-1.5 pr-3 text-left font-medium">
              Rang
            </th>
            <th scope="col" className="py-1.5 text-left font-medium">
              Réponse
            </th>
            <th scope="col" className="w-2/5 py-1.5 font-medium">
              <span className="sr-only">Part</span>
            </th>
            <th scope="col" className="w-16 py-1.5 text-right font-medium">
              Nombre
            </th>
            <th scope="col" className="w-14 py-1.5 text-right font-medium">
              Part
            </th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.key} className={cn("border-t", row.count === 0 && "text-muted-foreground")}>
              <td className="py-2 pr-3">{row.count === 0 ? "—" : row.rank}</td>
              <th scope="row" className="py-2 pr-3 text-left font-normal">
                {row.label}
              </th>
              <td className="py-2 pr-3">
                <Bar percent={row.percent} />
              </td>
              <td className="py-2 text-right">{row.count}</td>
              <td className="py-2 text-right">{row.percent} %</td>
            </tr>
          ))}
        </tbody>
      </table>
      {multiple && (
        <p className="text-xs text-muted-foreground">
          Chaque répondant peut cocher plusieurs réponses : le total des parts dépasse 100 %.
        </p>
      )}
    </div>
  );
}

const NPS_TONES = {
  detractors: "fill-destructive/70",
  passives: "fill-muted-foreground/50",
  promoters: "fill-success",
} as const;
const npsGroupOf = (score: number) => (score <= 6 ? "detractors" : score <= 8 ? "passives" : "promoters");

function NpsDetail({ question }: { question: ReportQuestion }) {
  const nps = npsBreakdown(question.distribution);
  const peak = Math.max(1, ...question.distribution.map((row) => row.count));
  const mid = median(question.distribution);

  return (
    <div className="grid gap-4">
      <dl className="grid gap-3 sm:grid-cols-3">
        <Figure
          label="Score NPS"
          value={nps.score === null ? "—" : signed(nps.score)}
          hint="% de promoteurs − % de détracteurs (de −100 à +100)"
        />
        <Figure
          label="Note moyenne"
          value={question.average === null ? "—" : `${number.format(question.average)} / 10`}
        />
        <Figure
          label="Note médiane"
          value={mid === null ? "—" : `${number.format(mid)} / 10`}
          hint="La moitié des notes est au-dessus"
        />
      </dl>

      <div className="grid gap-2 sm:grid-cols-3">
        {nps.groups.map((group) => (
          <div key={group.key} className="grid gap-1.5 rounded-lg border p-3 text-sm">
            <div className="flex items-baseline justify-between gap-2">
              <span className="font-medium">{group.label}</span>
              <span className="text-xs text-muted-foreground">notes {group.range}</span>
            </div>
            <Bar percent={group.percent} tone={NPS_TONES[group.key]} />
            <span className="tabular-nums">
              {plural(group.count, "réponse")} · {group.percent} %
            </span>
          </div>
        ))}
      </div>

      <figure className="grid gap-2">
        <figcaption className="text-sm font-medium">Nombre de réponses par note</figcaption>
        <svg viewBox="0 0 330 120" className="h-36 w-full" role="img" aria-label="Distribution des notes de 0 à 10">
          {question.distribution.map((row, index) => {
            const height = (row.count / peak) * 78;
            return (
              <g key={row.value}>
                <rect
                  x={index * 30 + 4}
                  y={98 - height}
                  width={22}
                  height={Math.max(height, row.count > 0 ? 2 : 0)}
                  rx={3}
                  className={NPS_TONES[npsGroupOf(row.value)]}
                />
                {row.count > 0 && (
                  <text
                    x={index * 30 + 15}
                    y={94 - height}
                    textAnchor="middle"
                    className="fill-foreground text-[9px] tabular-nums"
                  >
                    {row.count}
                  </text>
                )}
                <text x={index * 30 + 15} y={114} textAnchor="middle" className="fill-muted-foreground text-[10px]">
                  {row.value}
                </text>
              </g>
            );
          })}
          <line x1={0} x2={330} y1={98.5} y2={98.5} className="stroke-border" />
        </svg>
        <table className="sr-only">
          <caption>Réponses par note</caption>
          <tbody>
            {question.distribution.map((row) => (
              <tr key={row.value}>
                <th scope="row">{row.value}</th>
                <td>{row.count}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </figure>
    </div>
  );
}

function NumberDetail({ question }: { question: ReportQuestion }) {
  const values = question.distribution.filter((row) => row.count > 0);
  const mid = median(question.distribution);
  const peak = Math.max(1, ...values.map((row) => row.count));

  return (
    <div className="grid gap-4">
      <dl className="grid gap-3 sm:grid-cols-4">
        <Figure label="Moyenne" value={question.average === null ? "—" : number.format(question.average)} />
        <Figure label="Médiane" value={mid === null ? "—" : number.format(mid)} />
        <Figure label="Plus petite" value={values[0] ? number.format(values[0].value) : "—"} />
        <Figure label="Plus grande" value={values.at(-1) ? number.format(values.at(-1)!.value) : "—"} />
      </dl>
      <table className="w-full text-sm tabular-nums">
        <caption className="sr-only">Réponses par valeur</caption>
        <thead className="text-xs text-muted-foreground">
          <tr>
            <th scope="col" className="py-1.5 text-left font-medium">
              Valeur
            </th>
            <th scope="col" className="w-1/2 py-1.5 font-medium">
              <span className="sr-only">Part</span>
            </th>
            <th scope="col" className="w-20 py-1.5 text-right font-medium">
              Réponses
            </th>
          </tr>
        </thead>
        <tbody>
          {values.map((row) => (
            <tr key={row.value} className="border-t">
              <th scope="row" className="py-2 text-left font-normal">
                {number.format(row.value)}
              </th>
              <td className="py-2 pr-3">
                <Bar percent={(row.count / peak) * 100} />
              </td>
              <td className="py-2 text-right">{row.count}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function QuestionDialog({
  questions,
  index,
  calls,
  onIndex,
}: {
  questions: readonly ReportQuestion[];
  index: number | null;
  calls: number;
  onIndex: (index: number | null) => void;
}) {
  const question = index === null ? null : questions[index];
  const go = (step: number) => index !== null && onIndex((index + step + questions.length) % questions.length);

  return (
    <Dialog open={question !== undefined && question !== null} onOpenChange={(open) => !open && onIndex(null)}>
      {question && index !== null && (
        <DialogContent
          className="flex max-h-[90dvh] flex-col gap-4 sm:max-w-2xl"
          // Flèches gauche / droite : question précédente / suivante (hors champ de saisie).
          onKeyDown={(event) => {
            if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
            if (event.target instanceof HTMLInputElement || event.target instanceof HTMLTextAreaElement) return;
            event.preventDefault();
            go(event.key === "ArrowLeft" ? -1 : 1);
          }}
        >
          <DialogHeader>
            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
              <span>
                Question {index + 1} sur {questions.length}
              </span>
              <Badge variant="secondary">{QUESTION_TYPES[question.type] ?? question.type}</Badge>
            </div>
            <DialogTitle className="leading-snug">{question.label}</DialogTitle>
            <DialogDescription>
              {plural(question.answered, "réponse")} sur {plural(calls, "appel")} ({share(question.answered, calls)} %).
              {question.answered < calls &&
                " Les autres appels n'ont pas atteint cette question (refus, non joint, condition d'affichage)."}
            </DialogDescription>
          </DialogHeader>

          <div className="min-h-0 flex-1 overflow-y-auto pr-1">
            {question.answered === 0 ? (
              <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                Aucune réponse à cette question avec les filtres actuels.
              </p>
            ) : question.type === "nps" ? (
              <NpsDetail question={question} />
            ) : question.options.length > 0 ? (
              <ChoiceDetail question={question} />
            ) : question.type === "number" ? (
              <NumberDetail question={question} />
            ) : (
              <p className="flex items-start gap-3 rounded-md border p-4 text-sm">
                <MessageSquareTextIcon className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
                <span>
                  {number.format(question.answered)} réponse{question.answered > 1 ? "s" : ""} libre
                  {question.answered > 1 ? "s" : ""} : elles ne se résument pas en chiffres. Lisez-les dans le PV de
                  chaque appel (liste « Appels passés » ci-dessous) ou dans l&apos;export Excel, une colonne par
                  question.
                </span>
              </p>
            )}
          </div>

          {questions.length > 1 && (
            <div className="flex items-center justify-between gap-2 border-t pt-3">
              <Button variant="outline" size="sm" onClick={() => go(-1)}>
                <ChevronLeftIcon data-icon="inline-start" />
                Précédente
              </Button>
              <span className="hidden text-xs text-muted-foreground sm:inline">Flèches ← → pour naviguer</span>
              <Button variant="outline" size="sm" onClick={() => go(1)}>
                Suivante
                <ChevronRightIcon data-icon="inline-end" />
              </Button>
            </div>
          )}
        </DialogContent>
      )}
    </Dialog>
  );
}

/**
 * Réponses au questionnaire : une ligne par question (réponse dominante, score ou moyenne), le
 * détail dans une fenêtre — au lieu d'afficher toutes les répartitions d'un coup.
 */
export function QuestionResults({ questions, calls }: { questions: readonly ReportQuestion[]; calls: number }) {
  const [open, setOpen] = useState<number | null>(null);

  if (questions.length === 0) return null;

  return (
    <Card className="lg:col-span-2">
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <ListChecksIcon className="size-4 text-muted-foreground" aria-hidden />
          Réponses au questionnaire
        </CardTitle>
        <CardDescription>Ouvrez une question pour sa répartition complète et sa lecture.</CardDescription>
      </CardHeader>
      <CardContent>
        <ol className="divide-y rounded-md border">
          {questions.map((question, index) => {
            const answeredShare = share(question.answered, calls);
            return (
              <li key={question.key}>
                <button
                  type="button"
                  onClick={() => setOpen(index)}
                  className="group grid w-full grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 px-3 py-2.5 text-left transition-colors hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:outline-none sm:grid-cols-[auto_minmax(0,1fr)_12rem_auto]"
                  aria-label={`${question.label} — ${headline(question)}. Voir le détail`}
                >
                  <span className="grid size-6 place-items-center rounded-full bg-muted text-xs font-medium tabular-nums">
                    {index + 1}
                  </span>
                  <span className="min-w-0">
                    <span className="block truncate text-sm font-medium">{question.label}</span>
                    <span className="block truncate text-xs text-muted-foreground">
                      {QUESTION_TYPES[question.type] ?? question.type} · {plural(question.answered, "réponse")}
                    </span>
                  </span>
                  <span className="col-start-2 row-start-2 grid gap-1 sm:col-start-3 sm:row-start-1">
                    <span className="truncate text-xs tabular-nums">{headline(question)}</span>
                    <Bar percent={answeredShare} tone="fill-muted-foreground/40" />
                  </span>
                  <ChevronRightIcon
                    className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                    aria-hidden
                  />
                </button>
              </li>
            );
          })}
        </ol>
        <p className="mt-2 text-xs text-muted-foreground">
          La barre grise sous chaque résumé : part des appels qui ont répondu à la question.
        </p>
      </CardContent>
      <QuestionDialog questions={questions} index={open} calls={calls} onIndex={setOpen} />
    </Card>
  );
}
