"use client";

import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { cn } from "@/lib/utils";

import { ACTION_LABELS, type Answers, type Question, renderScript } from "../definition";

const NPS = Array.from({ length: 11 }, (_, i) => i);

/**
 * Une question pendant l'appel : libellé (variables remplies), consigne, saisie adaptée au type.
 * Les choix sont de grands boutons numérotés (touches 1 à 9 sur la question en cours).
 */
export function CallQuestion({
  question,
  position,
  value,
  current,
  error,
  variables,
  onChange,
}: {
  question: Question;
  position: number;
  value: Answers[string];
  /** Question en cours : les touches 1 à 9 y répondent. */
  current: boolean;
  error?: string;
  variables: Record<string, string | null>;
  onChange: (value: Answers[string]) => void;
}) {
  const id = `call-q-${question.key}`;
  const multiple = question.type === "multiple_choice";
  const selected = (key: string) => (Array.isArray(value) ? value.includes(key) : value === key);

  const toggle = (key: string) => {
    if (!multiple) return onChange(value === key ? null : key);
    const list = Array.isArray(value) ? value : [];
    onChange(list.includes(key) ? list.filter((k) => k !== key) : [...list, key]);
  };

  return (
    <fieldset
      id={id}
      tabIndex={-1}
      className={cn(
        // Marges de défilement : la question atteinte d'un clic n'est jamais sous la barre d'issue.
        "grid scroll-mt-24 scroll-mb-64 gap-2.5 rounded-lg border p-4 transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
        current && "border-primary/60 bg-primary/5",
        error && "border-destructive/60",
      )}
      aria-describedby={error ? `${id}-error` : undefined}
    >
      <legend className="sr-only">Question {position}</legend>
      <p className="text-base leading-snug font-medium" id={`${id}-label`}>
        <span className="mr-2 text-muted-foreground tabular-nums">{position}.</span>
        {renderScript(question.label, variables)}
        {question.required && <span className="text-destructive"> *</span>}
      </p>
      {question.help && <p className="text-sm text-muted-foreground">{question.help}</p>}

      {question.options.length > 0 && (
        <div className="flex flex-wrap gap-2" role={multiple ? "group" : "radiogroup"} aria-labelledby={`${id}-label`}>
          {question.options.map((option, index) => (
            <button
              key={option.key}
              type="button"
              role={multiple ? "checkbox" : "radio"}
              aria-checked={selected(option.key)}
              onClick={() => toggle(option.key)}
              className={cn(
                "inline-flex min-h-10 items-center gap-2 rounded-md border px-3 py-2 text-left text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
                selected(option.key) ? "border-primary bg-primary/10 font-medium" : "bg-card hover:bg-accent",
              )}
            >
              {current && index < 9 && (
                <kbd className="rounded border bg-muted px-1 font-mono text-[11px] text-muted-foreground">
                  {index + 1}
                </kbd>
              )}
              {option.label}
              {option.action && <span className="text-xs text-muted-foreground">· {ACTION_LABELS[option.action]}</span>}
            </button>
          ))}
        </div>
      )}

      {question.type === "nps" && (
        <div className="flex flex-wrap gap-1" role="radiogroup" aria-labelledby={`${id}-label`}>
          {NPS.map((score) => (
            <button
              key={score}
              type="button"
              role="radio"
              aria-checked={value === score}
              onClick={() => onChange(value === score ? null : score)}
              className={cn(
                "size-10 rounded-md border text-sm tabular-nums outline-none focus-visible:ring-2 focus-visible:ring-ring",
                value === score ? "border-primary bg-primary/10 font-semibold" : "bg-card hover:bg-accent",
              )}
            >
              {score}
            </button>
          ))}
        </div>
      )}

      {question.type === "short_text" && (
        <Input
          aria-labelledby={`${id}-label`}
          maxLength={255}
          value={typeof value === "string" ? value : ""}
          onChange={(event) => onChange(event.target.value)}
        />
      )}
      {question.type === "long_text" && (
        <Textarea
          aria-labelledby={`${id}-label`}
          rows={3}
          maxLength={2000}
          value={typeof value === "string" ? value : ""}
          onChange={(event) => onChange(event.target.value)}
        />
      )}
      {question.type === "number" && (
        <Input
          aria-labelledby={`${id}-label`}
          type="number"
          inputMode="decimal"
          className="w-40"
          min={question.min ?? undefined}
          max={question.max ?? undefined}
          value={typeof value === "number" || typeof value === "string" ? value : ""}
          onChange={(event) => onChange(event.target.value === "" ? null : Number(event.target.value))}
        />
      )}
      {question.type === "date" && (
        <Input
          aria-labelledby={`${id}-label`}
          type="date"
          className="w-48"
          value={typeof value === "string" ? value : ""}
          onChange={(event) => onChange(event.target.value || null)}
        />
      )}

      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive" role="alert">
          {error}
        </p>
      )}
    </fieldset>
  );
}
