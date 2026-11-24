"use client";

import {
  ArrowDownIcon,
  ArrowUpIcon,
  ChevronDownIcon,
  CopyIcon,
  GitBranchIcon,
  IdCardIcon,
  Trash2Icon,
  TriangleAlertIcon,
} from "lucide-react";
import { useEffect, useRef } from "react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Field, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { useCustomerLanguages } from "@/components/brand/branding-context";
import { cn } from "@/lib/utils";

import {
  type Definition,
  PROFILE_FIELD_LABELS,
  type ProfileField,
  type Question,
  type QuestionType,
  TYPE_LABELS,
  hasOptions,
  isProfileFieldFree,
  profileLinkIncomplete,
  summarize,
} from "../definition";

import { OptionsEditor } from "./options-editor";

export type QuestionEditorHandlers = {
  onChange: (patch: Partial<Question>) => void;
  onRelabel: (label: string) => void;
  onMove: (delta: -1 | 1) => void;
  onRemove: () => void;
  onDuplicate: () => void;
  onAddOption: () => void;
  onReplaceOptions: (labels: string[]) => void;
  /** Lier la question à un champ de la fiche client (null = délier). */
  onLinkProfile: (field: ProfileField | null) => void;
};

/**
 * Une question du concepteur. Repliée : une ligne (libellé + résumé) ; dépliée : l'édition
 * complète. Une seule question ouverte à la fois : la page reste courte, l'œil va à l'essentiel.
 * La condition « afficher si » ne propose que les questions à choix placées AVANT (règle de l'API).
 */
export function QuestionEditor({
  definition,
  index,
  errors,
  publishedKeys,
  expanded,
  autoFocus,
  onToggle,
  handlers,
}: {
  definition: Definition;
  index: number;
  errors: string[];
  publishedKeys: ReadonlySet<string>;
  expanded: boolean;
  /** Question tout juste ajoutée : curseur dans son libellé. */
  autoFocus: boolean;
  onToggle: () => void;
  handlers: QuestionEditorHandlers;
}) {
  const labelInput = useRef<HTMLTextAreaElement>(null);
  const languages = useCustomerLanguages();

  useEffect(() => {
    if (expanded && autoFocus) labelInput.current?.select();
  }, [expanded, autoFocus]);

  const question = definition.questions[index];
  if (!question) return null;

  const id = `q-${index}`;
  const sources = definition.questions.slice(0, index).filter((q) => hasOptions(q.type));
  const source = question.visible_if ? sources.find((q) => q.key === question.visible_if?.question) : undefined;
  const hasErrors = errors.length > 0;

  return (
    <Card className={cn("gap-0 py-0", hasErrors && "border-destructive/60", expanded && "ring-1 ring-ring/40")}>
      <div className="flex items-center gap-2 py-2 pr-2 pl-3">
        <button
          type="button"
          aria-expanded={expanded}
          aria-controls={`${id}-body`}
          onClick={onToggle}
          className="flex min-w-0 flex-1 items-center gap-3 rounded-md py-1 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring"
        >
          <span
            className="flex size-6 shrink-0 items-center justify-center rounded-full bg-secondary text-xs font-semibold tabular-nums"
            aria-hidden
          >
            {index + 1}
          </span>
          <span className="grid min-w-0 flex-1">
            <span className={cn("truncate text-sm", expanded ? "font-semibold" : "font-medium")}>
              {question.label || "Question sans libellé"}
            </span>
            <span className="flex items-center gap-1.5 truncate text-xs text-muted-foreground">
              {hasErrors && <TriangleAlertIcon className="size-3 shrink-0 text-destructive" aria-label="À corriger" />}
              {question.visible_if && <GitBranchIcon className="size-3 shrink-0" aria-hidden />}
              {summarize(question)}
            </span>
          </span>
          <ChevronDownIcon
            className={cn("size-4 shrink-0 text-muted-foreground transition-transform", expanded && "rotate-180")}
            aria-hidden
          />
        </button>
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
            className="size-8"
            aria-label={`Dupliquer la question ${index + 1}`}
            onClick={handlers.onDuplicate}
          >
            <CopyIcon />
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
      </div>

      {expanded && (
        <CardContent id={`${id}-body`} className="grid gap-4 border-t pt-4 pb-4">
          <div className="grid gap-4 sm:grid-cols-[1fr_12rem]">
            <Field>
              <FieldLabel htmlFor={`${id}-label`}>Question lue au client</FieldLabel>
              <Textarea
                ref={labelInput}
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
              <Select
                value={question.type}
                onValueChange={(value) => handlers.onChange({ type: value as QuestionType })}
              >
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

          {hasOptions(question.type) && (
            <OptionsEditor
              options={question.options}
              onChange={(options) => handlers.onChange({ options })}
              onAdd={handlers.onAddOption}
              onReplace={handlers.onReplaceOptions}
              languages={question.profile_field === "preferred_language" ? languages : undefined}
            />
          )}

          {question.type === "single_choice" && (
            <ProfileLink
              id={id}
              question={question}
              available={isProfileFieldFree(definition, "preferred_language", index)}
              onLink={handlers.onLinkProfile}
            />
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

          <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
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
            {sources.length > 0 && (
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
                  Selon une réponse précédente
                </Label>
              </div>
            )}
          </div>

          {question.visible_if && (
            <fieldset className="grid gap-2 rounded-md border border-dashed p-3">
              <legend className="px-1 text-xs text-muted-foreground">Afficher seulement si…</legend>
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
                              equals: value === true ? [...equals, option.key] : equals.filter((k) => k !== option.key),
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
            </fieldset>
          )}

          <details className="text-sm">
            <summary className="cursor-pointer text-muted-foreground hover:text-foreground">
              Plus d&apos;options
            </summary>
            <div className="mt-3 grid gap-3">
              <Field>
                <FieldLabel htmlFor={`${id}-help`}>Consigne pour l&apos;agent</FieldLabel>
                <Input
                  id={`${id}-help`}
                  maxLength={1000}
                  placeholder="Ex. Reformuler si le client hésite"
                  value={question.help ?? ""}
                  onChange={(event) => handlers.onChange({ help: event.target.value || null })}
                />
              </Field>
              <p className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                Colonne d&apos;export : <code>{question.key}</code>
                {publishedKeys.has(question.key) && <Badge variant="outline">Déjà publiée, clé figée</Badge>}
              </p>
            </div>
          </details>

          {hasErrors && (
            <ul className="grid gap-1 text-sm text-destructive" role="alert">
              {errors.map((message) => (
                <li key={message}>{message}</li>
              ))}
            </ul>
          )}
        </CardContent>
      )}
    </Card>
  );
}

/**
 * Liaison à la fiche client (US-3.9) : la réponse devient la langue préférée du client reconnu.
 * Un seul champ par question et une seule question par champ (règles de l'API, rappelées ici).
 */
function ProfileLink({
  id,
  question,
  available,
  onLink,
}: {
  id: string;
  question: Question;
  available: boolean;
  onLink: (field: ProfileField | null) => void;
}) {
  const linked = question.profile_field === "preferred_language";

  return (
    <div className="grid gap-2 rounded-md border border-dashed p-3">
      <div className="flex items-start gap-2">
        <Checkbox
          id={`${id}-profile`}
          checked={linked}
          disabled={!linked && !available}
          onCheckedChange={(checked) => onLink(checked === true ? "preferred_language" : null)}
          aria-describedby={`${id}-profile-hint`}
        />
        <div className="grid gap-1">
          <Label htmlFor={`${id}-profile`} className="flex items-center gap-1.5 font-normal">
            <IdCardIcon className="size-3.5 text-muted-foreground" aria-hidden />
            Enregistrer la réponse sur la fiche client :{" "}
            {PROFILE_FIELD_LABELS.preferred_language.toLocaleLowerCase("fr")}
          </Label>
          <p id={`${id}-profile-hint`} className="text-xs text-muted-foreground">
            {!linked && !available
              ? "Une autre question de ce questionnaire alimente déjà la langue préférée."
              : "Le dernier appel l'emporte. Un choix qui n'enregistre rien (« Autre ») laisse la fiche inchangée."}
          </p>
        </div>
      </div>
      {profileLinkIncomplete(question) && (
        <p className="flex items-center gap-1.5 text-xs text-warning" role="status">
          <TriangleAlertIcon className="size-3.5" aria-hidden />
          Indiquez la langue enregistrée pour au moins un choix.
        </p>
      )}
    </div>
  );
}
