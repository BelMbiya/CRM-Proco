"use client";

import { ArrowDownIcon, ArrowUpIcon, GitBranchIcon, PlusIcon, Trash2Icon, XIcon } from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Field, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { cn } from "@/lib/utils";

import {
  ACTION_LABELS,
  type Definition,
  MAX_OPTIONS,
  type OptionAction,
  type Question,
  type QuestionType,
  TYPE_LABELS,
  hasOptions,
} from "../definition";

const NO_ACTION = "none";

export type QuestionEditorHandlers = {
  onChange: (patch: Partial<Question>) => void;
  onRelabel: (label: string) => void;
  onMove: (delta: -1 | 1) => void;
  onRemove: () => void;
  onAddOption: () => void;
};

/**
 * Une question du concepteur. Les choix portent l'effet de la réponse sur l'appel (terminer,
 * rappeler, proposer un ticket, hors cible) ; la condition « afficher si » ne propose que les
 * questions à choix placées AVANT (règle de l'API).
 */
export function QuestionEditor({
  definition,
  index,
  errors,
  publishedKeys,
  handlers,
}: {
  definition: Definition;
  index: number;
  errors: string[];
  publishedKeys: ReadonlySet<string>;
  handlers: QuestionEditorHandlers;
}) {
  const question = definition.questions[index];
  if (!question) return null;

  const id = `q-${index}`;
  const sources = definition.questions.slice(0, index).filter((q) => hasOptions(q.type));
  const source = question.visible_if ? sources.find((q) => q.key === question.visible_if?.question) : undefined;

  const setOption = (optionIndex: number, patch: { label?: string; action?: OptionAction | null }) =>
    handlers.onChange({
      options: question.options.map((option, i) => (i === optionIndex ? { ...option, ...patch } : option)),
    });

  return (
    <Card className={cn(errors.length > 0 && "border-destructive/60")} aria-labelledby={`${id}-title`}>
      <CardHeader className="flex flex-row items-start gap-3">
        <span
          className="mt-1 flex size-6 shrink-0 items-center justify-center rounded-full bg-secondary text-xs font-semibold tabular-nums"
          aria-hidden
        >
          {index + 1}
        </span>
        <div className="grid min-w-0 flex-1 gap-1">
          <h3 id={`${id}-title`} className="sr-only">
            Question {index + 1}
          </h3>
          <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
            <code title="Clé stable : nom de la colonne dans les exports">{question.key}</code>
            {publishedKeys.has(question.key) && <Badge variant="outline">Déjà publiée</Badge>}
            {question.visible_if && (
              <Badge variant="outline" className="gap-1">
                <GitBranchIcon className="size-3" aria-hidden />
                Conditionnelle
              </Badge>
            )}
          </div>
        </div>
        <div className="flex shrink-0 items-center">
          <Button
            variant="ghost"
            size="icon"
            className="size-8"
            aria-label={`Monter la question ${index + 1}`}
            disabled={index === 0}
            onClick={() => handlers.onMove(-1)}
          >
            <ArrowUpIcon />
          </Button>
          <Button
            variant="ghost"
            size="icon"
            className="size-8"
            aria-label={`Descendre la question ${index + 1}`}
            disabled={index === definition.questions.length - 1}
            onClick={() => handlers.onMove(1)}
          >
            <ArrowDownIcon />
          </Button>
          <Button
            variant="ghost"
            size="icon"
            className="size-8 text-destructive hover:text-destructive"
            aria-label={`Supprimer la question ${index + 1}`}
            onClick={handlers.onRemove}
          >
            <Trash2Icon />
          </Button>
        </div>
      </CardHeader>

      <CardContent className="grid gap-4">
        <div className="grid gap-4 sm:grid-cols-[1fr_12rem]">
          <Field>
            <FieldLabel htmlFor={`${id}-label`}>Question lue au client</FieldLabel>
            <Textarea
              id={`${id}-label`}
              rows={2}
              maxLength={500}
              value={question.label}
              className="resize-y"
              onChange={(event) => handlers.onRelabel(event.target.value)}
            />
          </Field>
          <Field>
            <FieldLabel htmlFor={`${id}-type`}>Type de réponse</FieldLabel>
            <Select value={question.type} onValueChange={(value) => handlers.onChange({ type: value as QuestionType })}>
              <SelectTrigger id={`${id}-type`} className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {(Object.keys(TYPE_LABELS) as QuestionType[]).map((type) => (
                  <SelectItem key={type} value={type}>
                    {TYPE_LABELS[type]}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Field>
        </div>

        <Field>
          <FieldLabel htmlFor={`${id}-help`}>Consigne pour l&apos;agent (facultatif)</FieldLabel>
          <Input
            id={`${id}-help`}
            maxLength={1000}
            placeholder="Ex. Reformuler si le client hésite"
            value={question.help ?? ""}
            onChange={(event) => handlers.onChange({ help: event.target.value || null })}
          />
        </Field>

        <div className="flex items-center gap-2">
          <Checkbox
            id={`${id}-required`}
            checked={question.required}
            onCheckedChange={(checked) => handlers.onChange({ required: checked === true })}
          />
          <Label htmlFor={`${id}-required`} className="font-normal">
            Réponse obligatoire
          </Label>
        </div>

        {hasOptions(question.type) && (
          <fieldset className="grid gap-2">
            <legend className="mb-1 text-sm font-medium">Choix proposés</legend>
            {question.options.map((option, optionIndex) => (
              <div key={option.key} className="grid gap-2 sm:grid-cols-[1fr_13rem_auto]">
                <Input
                  aria-label={`Choix ${optionIndex + 1}`}
                  maxLength={200}
                  value={option.label}
                  onChange={(event) => setOption(optionIndex, { label: event.target.value })}
                />
                <Select
                  value={option.action ?? NO_ACTION}
                  onValueChange={(value) =>
                    setOption(optionIndex, { action: value === NO_ACTION ? null : (value as OptionAction) })
                  }
                >
                  <SelectTrigger aria-label={`Effet du choix ${option.label}`} className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={NO_ACTION}>Continuer l&apos;entretien</SelectItem>
                    {(Object.keys(ACTION_LABELS) as OptionAction[]).map((action) => (
                      <SelectItem key={action} value={action}>
                        {ACTION_LABELS[action]}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                <Button
                  variant="ghost"
                  size="icon"
                  aria-label={`Retirer le choix ${option.label}`}
                  disabled={question.options.length <= 1}
                  onClick={() => handlers.onChange({ options: question.options.filter((_, i) => i !== optionIndex) })}
                >
                  <XIcon />
                </Button>
              </div>
            ))}
            <Button
              variant="outline"
              size="sm"
              className="w-fit"
              disabled={question.options.length >= MAX_OPTIONS}
              onClick={handlers.onAddOption}
            >
              <PlusIcon data-icon="inline-start" />
              Ajouter un choix
            </Button>
          </fieldset>
        )}

        {question.type === "number" && (
          <div className="grid grid-cols-2 gap-4 sm:max-w-sm">
            <Field>
              <FieldLabel htmlFor={`${id}-min`}>Minimum</FieldLabel>
              <Input
                id={`${id}-min`}
                type="number"
                value={question.min ?? ""}
                onChange={(event) =>
                  handlers.onChange({ min: event.target.value === "" ? null : Number(event.target.value) })
                }
              />
            </Field>
            <Field>
              <FieldLabel htmlFor={`${id}-max`}>Maximum</FieldLabel>
              <Input
                id={`${id}-max`}
                type="number"
                value={question.max ?? ""}
                onChange={(event) =>
                  handlers.onChange({ max: event.target.value === "" ? null : Number(event.target.value) })
                }
              />
            </Field>
          </div>
        )}

        {sources.length > 0 && (
          <fieldset className="grid gap-2 rounded-md border border-dashed p-3">
            <div className="flex items-center gap-2">
              <Checkbox
                id={`${id}-conditional`}
                checked={question.visible_if !== null}
                onCheckedChange={(checked) => {
                  const last = sources.at(-1);
                  handlers.onChange({
                    visible_if:
                      checked === true && last ? { question: last.key, equals: [last.options[0]?.key ?? ""] } : null,
                  });
                }}
              />
              <Label htmlFor={`${id}-conditional`} className="font-normal">
                N&apos;afficher que selon une réponse précédente
              </Label>
            </div>

            {question.visible_if && (
              <div className="grid gap-2 pl-6">
                <Select
                  value={question.visible_if.question}
                  onValueChange={(key) => {
                    const next = sources.find((q) => q.key === key);
                    handlers.onChange({ visible_if: { question: key, equals: [next?.options[0]?.key ?? ""] } });
                  }}
                >
                  <SelectTrigger aria-label="Question dont dépend l'affichage" className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {sources.map((q) => (
                      <SelectItem key={q.key} value={q.key}>
                        {definition.questions.indexOf(q) + 1}. {q.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                <div
                  className="flex flex-wrap gap-x-4 gap-y-2"
                  role="group"
                  aria-label="Réponses qui affichent la question"
                >
                  {source?.options.map((option) => {
                    const checked = question.visible_if?.equals.includes(option.key) ?? false;
                    const optionId = `${id}-when-${option.key}`;

                    return (
                      <div key={option.key} className="flex items-center gap-2">
                        <Checkbox
                          id={optionId}
                          checked={checked}
                          onCheckedChange={(value) => {
                            const equals = question.visible_if?.equals ?? [];
                            handlers.onChange({
                              visible_if: {
                                question: question.visible_if?.question ?? "",
                                equals:
                                  value === true ? [...equals, option.key] : equals.filter((k) => k !== option.key),
                              },
                            });
                          }}
                        />
                        <Label htmlFor={optionId} className="font-normal">
                          {option.label}
                        </Label>
                      </div>
                    );
                  })}
                </div>
              </div>
            )}
          </fieldset>
        )}

        {errors.length > 0 && (
          <ul className="grid gap-1 text-sm text-destructive" role="alert">
            {errors.map((message) => (
              <li key={message}>{message}</li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}
