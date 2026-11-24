"use client";

import { ChevronDownIcon, CornerDownLeftIcon, SparklesIcon } from "lucide-react";
import { useState } from "react";

import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";

import { MAX_QUESTIONS, type NewQuestionKind, QUESTION_KINDS, QUESTION_TEMPLATES } from "../definition";

/** Types les plus courants en un clic ; les autres dans « Plus ». */
const MAIN_KINDS: NewQuestionKind[] = ["yes_no", "single_choice", "short_text", "nps"];
const SHORT_LABELS: Partial<Record<NewQuestionKind, string>> = {
  yes_no: "Oui / Non",
  single_choice: "Choix",
  short_text: "Texte",
  nps: "Note 0-10",
};

/**
 * Ajout express : taper la question, Entrée. Le type choisi reste sélectionné pour enchaîner.
 * Modèles : questions complètes (choix et effets réglés) en un clic.
 */
export function QuickAddBar({
  count,
  onAdd,
  onTemplate,
}: {
  count: number;
  onAdd: (label: string, kind: NewQuestionKind) => void;
  onTemplate: (templateId: string) => void;
}) {
  const [label, setLabel] = useState("");
  const [kind, setKind] = useState<NewQuestionKind>("single_choice");
  const full = count >= MAX_QUESTIONS;
  const other = QUESTION_KINDS.filter((k) => !MAIN_KINDS.includes(k.value));
  const otherSelected = other.find((k) => k.value === kind);

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    if (label.trim() === "") return;
    onAdd(label, kind);
    setLabel("");
  };

  return (
    <div className="grid gap-3 rounded-lg border bg-card p-3">
      <form onSubmit={submit} className="grid gap-2">
        <div className="relative">
          <Input
            aria-label="Nouvelle question"
            placeholder={full ? "50 questions au plus" : "Tapez une question puis Entrée…"}
            maxLength={500}
            value={label}
            disabled={full}
            className="pr-24"
            onChange={(event) => setLabel(event.target.value)}
          />
          <Button
            type="submit"
            size="sm"
            variant="ghost"
            className="absolute top-1/2 right-1 h-7 -translate-y-1/2 text-xs"
            disabled={full || label.trim() === ""}
          >
            <CornerDownLeftIcon data-icon="inline-start" />
            Ajouter
          </Button>
        </div>
        <div role="radiogroup" aria-label="Type de réponse" className="flex flex-wrap items-center gap-1">
          {MAIN_KINDS.map((value) => (
            <button
              key={value}
              type="button"
              role="radio"
              aria-checked={kind === value}
              onClick={() => setKind(value)}
              className={cn(
                "h-7 rounded-md px-2.5 text-xs font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
                kind === value ? "bg-secondary text-foreground" : "text-muted-foreground hover:text-foreground",
              )}
            >
              {SHORT_LABELS[value]}
            </button>
          ))}
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <button
                type="button"
                className={cn(
                  "inline-flex h-7 items-center gap-1 rounded-md px-2.5 text-xs font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring",
                  otherSelected ? "bg-secondary text-foreground" : "text-muted-foreground hover:text-foreground",
                )}
              >
                {otherSelected?.label ?? "Plus"}
                <ChevronDownIcon className="size-3" aria-hidden />
              </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
              {other.map((option) => (
                <DropdownMenuItem key={option.value} onSelect={() => setKind(option.value)}>
                  <span className="grid">
                    <span>{option.label}</span>
                    <span className="text-xs text-muted-foreground">{option.hint}</span>
                  </span>
                </DropdownMenuItem>
              ))}
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </form>

      <div className="flex flex-wrap items-center gap-1.5 border-t pt-3">
        <span className="mr-1 flex items-center gap-1 text-xs text-muted-foreground">
          <SparklesIcon className="size-3.5" aria-hidden />
          Modèles
        </span>
        {QUESTION_TEMPLATES.map((template) => (
          <Button
            key={template.id}
            type="button"
            variant="outline"
            size="sm"
            className="h-7 text-xs"
            title={template.hint}
            disabled={full}
            onClick={() => onTemplate(template.id)}
          >
            {template.label}
          </Button>
        ))}
      </div>
    </div>
  );
}
