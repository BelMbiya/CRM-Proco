"use client";

import { EyeIcon, RotateCcwIcon } from "lucide-react";
import { useState } from "react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { cn } from "@/lib/utils";

import { ACTION_LABELS, type Answers, type Definition, renderScript, visibleQuestions } from "../definition";

/** Valeurs d'exemple : le concepteur voit le script tel que l'agent le lira. */
const SAMPLE = {
  "client.nom": "M. Kabeya",
  "client.telephone": "+243 81 569 8378",
  "client.langue": "Lingala",
  "agent.nom": "Esther Lemande",
  "agent.prenom": "Esther",
  "campagne.nom": "RNPS Détracteurs",
  "campagne.periode": "Mars 2026",
  commanditaire: "Vodacom Congo",
};

const NPS = Array.from({ length: 11 }, (_, i) => String(i));

/**
 * Aperçu interactif : même déroulé que le poste d'appel (variables remplies, conditions
 * « afficher si » appliquées, effet des réponses signalé). Rien n'est enregistré.
 */
export function QuestionnairePreview({ definition }: { definition: Definition }) {
  const [answers, setAnswers] = useState<Answers>({});
  const questions = visibleQuestions(definition, answers);

  const choose = (key: string, value: string, multiple: boolean) =>
    setAnswers((current) => {
      if (!multiple) return { ...current, [key]: current[key] === value ? undefined : value };
      const list = Array.isArray(current[key]) ? (current[key] as string[]) : [];
      return { ...current, [key]: list.includes(value) ? list.filter((v) => v !== value) : [...list, value] };
    });

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <EyeIcon className="size-4 text-muted-foreground" aria-hidden />
          Aperçu agent
        </CardTitle>
        <CardDescription>Variables remplies avec un exemple. Les réponses ne sont pas enregistrées.</CardDescription>
        <CardAction>
          <Button variant="ghost" size="sm" onClick={() => setAnswers({})} disabled={Object.keys(answers).length === 0}>
            <RotateCcwIcon data-icon="inline-start" />
            Recommencer
          </Button>
        </CardAction>
      </CardHeader>
      <CardContent className="grid gap-5 text-sm">
        {definition.intro && (
          <p className="rounded-md bg-muted/60 p-3 leading-relaxed whitespace-pre-line">
            {renderScript(definition.intro, SAMPLE)}
          </p>
        )}

        <ol className="grid gap-4">
          {questions.map((question) => {
            const position = definition.questions.indexOf(question) + 1;
            const answer = answers[question.key];

            return (
              <li key={question.key} className="grid gap-2">
                <p className="font-medium">
                  {position}. {renderScript(question.label, SAMPLE)}
                  {question.required && <span className="text-destructive"> *</span>}
                </p>
                {question.help && <p className="text-xs text-muted-foreground">{question.help}</p>}

                {question.options.length > 0 ? (
                  <div className="flex flex-wrap gap-2">
                    {question.options.map((option) => {
                      const selected = Array.isArray(answer) ? answer.includes(option.key) : answer === option.key;

                      return (
                        <button
                          key={option.key}
                          type="button"
                          aria-pressed={selected}
                          onClick={() => choose(question.key, option.key, question.type === "multiple_choice")}
                          className={cn(
                            "rounded-md border px-3 py-1.5 text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
                            selected ? "border-primary bg-primary/10 font-medium" : "hover:bg-accent",
                          )}
                        >
                          {option.label}
                        </button>
                      );
                    })}
                  </div>
                ) : question.type === "nps" ? (
                  <div className="flex flex-wrap gap-1" role="group" aria-label="Note de 0 à 10">
                    {NPS.map((score) => (
                      <button
                        key={score}
                        type="button"
                        aria-pressed={answer === score}
                        onClick={() => choose(question.key, score, false)}
                        className={cn(
                          "size-8 rounded-md border text-sm tabular-nums outline-none focus-visible:ring-2 focus-visible:ring-ring",
                          answer === score ? "border-primary bg-primary/10 font-medium" : "hover:bg-accent",
                        )}
                      >
                        {score}
                      </button>
                    ))}
                  </div>
                ) : (
                  <p className="rounded-md border border-dashed px-3 py-2 text-muted-foreground">
                    {question.type === "long_text"
                      ? "Commentaire libre…"
                      : question.type === "date"
                        ? "JJ/MM/AAAA"
                        : "Réponse…"}
                  </p>
                )}

                {question.options
                  .filter(
                    (option) =>
                      (Array.isArray(answer) ? answer.includes(option.key) : answer === option.key) && option.action,
                  )
                  .map((option) => (
                    <Badge key={option.key} variant="secondary" className="w-fit">
                      → {option.action ? ACTION_LABELS[option.action] : ""}
                    </Badge>
                  ))}
              </li>
            );
          })}
        </ol>

        {definition.closing && (
          <p className="rounded-md bg-muted/60 p-3 leading-relaxed whitespace-pre-line">
            {renderScript(definition.closing, SAMPLE)}
          </p>
        )}
      </CardContent>
    </Card>
  );
}
