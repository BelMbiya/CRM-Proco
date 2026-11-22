"use client";

import { BracesIcon, TriangleAlertIcon } from "lucide-react";
import { useRef } from "react";

import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Field, FieldDescription, FieldError, FieldLabel } from "@/components/ui/field";
import { Textarea } from "@/components/ui/textarea";

import { SCRIPT_VARIABLES, unknownVariables } from "../definition";

/**
 * Texte de script (accroche, conclusion) avec insertion de variables au curseur.
 * Les variables inconnues sont signalées avant l'envoi (l'API les refuserait).
 */
export function ScriptField({
  id,
  label,
  description,
  value,
  maxLength,
  rows = 3,
  disabled,
  error,
  onChange,
}: {
  id: string;
  label: string;
  description?: string;
  value: string;
  maxLength: number;
  rows?: number;
  disabled?: boolean;
  error?: string | null;
  onChange: (value: string) => void;
}) {
  const textarea = useRef<HTMLTextAreaElement>(null);
  const unknown = unknownVariables(value);

  const insert = (name: string) => {
    const element = textarea.current;
    const token = `{${name}}`;
    const start = element?.selectionStart ?? value.length;
    const end = element?.selectionEnd ?? value.length;
    onChange(`${value.slice(0, start)}${token}${value.slice(end)}`);

    // Replacer le curseur après la variable insérée (après le rendu).
    requestAnimationFrame(() => {
      element?.focus();
      element?.setSelectionRange(start + token.length, start + token.length);
    });
  };

  const invalid = Boolean(error) || unknown.length > 0;

  return (
    <Field data-invalid={invalid ? true : undefined}>
      <div className="flex items-center justify-between gap-2">
        <FieldLabel htmlFor={id}>{label}</FieldLabel>
        {!disabled && (
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button type="button" variant="ghost" size="sm" className="h-7 text-xs">
                <BracesIcon data-icon="inline-start" />
                Variable
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuLabel>Remplie automatiquement à l&apos;appel</DropdownMenuLabel>
              {Object.entries(SCRIPT_VARIABLES).map(([name, variable]) => (
                <DropdownMenuItem key={name} onSelect={() => insert(name)}>
                  <span className="flex-1">{variable.label}</span>
                  <code className="text-xs text-muted-foreground">{`{${name}}`}</code>
                </DropdownMenuItem>
              ))}
            </DropdownMenuContent>
          </DropdownMenu>
        )}
      </div>
      <Textarea
        ref={textarea}
        id={id}
        rows={rows}
        maxLength={maxLength}
        value={value}
        disabled={disabled}
        aria-invalid={invalid ? true : undefined}
        className="resize-y"
        onChange={(event) => onChange(event.target.value)}
      />
      {description && <FieldDescription>{description}</FieldDescription>}
      {unknown.length > 0 && (
        <p className="flex items-center gap-1.5 text-sm text-destructive" role="alert">
          <TriangleAlertIcon className="size-4" aria-hidden />
          Variable inconnue : {unknown.map((name) => `{${name}}`).join(", ")}
        </p>
      )}
      <FieldError>{error}</FieldError>
    </Field>
  );
}
