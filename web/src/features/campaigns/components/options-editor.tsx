"use client";

import { ClipboardPasteIcon, PlusIcon, XIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import type { Language } from "@/features/customers/languages";
import { cn } from "@/lib/utils";

import { ACTION_LABELS, MAX_OPTIONS, type Option, type OptionAction, parseOptionLines } from "../definition";

const NO_ACTION = "none";
const NO_VALUE = "none";

/**
 * Choix d'une question, au clavier :
 * - Entrée dans un choix → nouveau choix juste après, curseur dedans ;
 * - Retour arrière dans un choix vide → le supprime et remonte au précédent ;
 * - « Coller une liste » → un choix par ligne (puces et numéros retirés), effets conservés.
 * Question liée à la fiche client (`languages` fourni) : chaque choix indique la langue enregistrée.
 */
export function OptionsEditor({
  options,
  onChange,
  onAdd,
  onReplace,
  languages,
}: {
  options: Option[];
  onChange: (options: Option[]) => void;
  onAdd: () => void;
  onReplace: (labels: string[]) => void;
  /** Langues proposées quand la question alimente la fiche client ; absent sinon. */
  languages?: readonly Language[];
}) {
  const inputs = useRef<(HTMLInputElement | null)[]>([]);
  const pendingFocus = useRef<number | null>(null);
  const [pasting, setPasting] = useState(false);
  const [pasted, setPasted] = useState("");

  const setFocusIndex = (index: number) => {
    pendingFocus.current = index;
  };

  // Après ajout ou suppression, placer le curseur dans le bon choix (une fois le rendu fait).
  useEffect(() => {
    if (pendingFocus.current === null) return;
    inputs.current[pendingFocus.current]?.focus();
    pendingFocus.current = null;
  });

  const set = (index: number, patch: Partial<Option>) =>
    onChange(options.map((option, i) => (i === index ? { ...option, ...patch } : option)));

  const lines = parseOptionLines(pasted);

  return (
    <fieldset className="grid gap-2">
      <legend className="mb-1 text-sm font-medium">Choix proposés</legend>

      {options.map((option, index) => (
        <div
          key={option.key}
          className={cn(
            "grid gap-2",
            languages ? "sm:grid-cols-[1fr_11rem_11rem_auto]" : "sm:grid-cols-[1fr_13rem_auto]",
          )}
        >
          <Input
            ref={(element) => {
              inputs.current[index] = element;
            }}
            aria-label={`Choix ${index + 1}`}
            maxLength={200}
            value={option.label}
            onChange={(event) => set(index, { label: event.target.value })}
            onKeyDown={(event) => {
              if (event.key === "Enter") {
                event.preventDefault();
                if (options.length < MAX_OPTIONS) {
                  onAdd();
                  setFocusIndex(options.length);
                }
              } else if (event.key === "Backspace" && option.label === "" && options.length > 1) {
                event.preventDefault();
                onChange(options.filter((_, i) => i !== index));
                setFocusIndex(Math.max(0, index - 1));
              }
            }}
          />
          <Select
            value={option.action ?? NO_ACTION}
            onValueChange={(value) => set(index, { action: value === NO_ACTION ? null : (value as OptionAction) })}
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
          {languages && (
            <Select
              value={option.profile_value ?? NO_VALUE}
              onValueChange={(value) => set(index, { profile_value: value === NO_VALUE ? null : value })}
            >
              <SelectTrigger aria-label={`Langue enregistrée pour le choix ${option.label}`} className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={NO_VALUE}>N&apos;enregistre rien</SelectItem>
                {languages.map((language) => (
                  <SelectItem key={language.code} value={language.code}>
                    Fiche : {language.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
          <Button
            variant="ghost"
            size="icon"
            aria-label={`Retirer le choix ${option.label}`}
            disabled={options.length <= 1}
            onClick={() => onChange(options.filter((_, i) => i !== index))}
          >
            <XIcon />
          </Button>
        </div>
      ))}

      <div className="flex flex-wrap items-center gap-2">
        <Button
          variant="outline"
          size="sm"
          disabled={options.length >= MAX_OPTIONS}
          onClick={() => {
            onAdd();
            setFocusIndex(options.length);
          }}
        >
          <PlusIcon data-icon="inline-start" />
          Ajouter un choix
        </Button>
        <Button variant="ghost" size="sm" onClick={() => setPasting(true)}>
          <ClipboardPasteIcon data-icon="inline-start" />
          Coller une liste
        </Button>
        <span className="text-xs text-muted-foreground">Entrée : choix suivant</span>
      </div>

      <Dialog
        open={pasting}
        onOpenChange={(open) => {
          setPasting(open);
          if (!open) setPasted("");
        }}
      >
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>Coller une liste de choix</DialogTitle>
            <DialogDescription>
              Un choix par ligne (depuis Forms, Excel ou Word). Puces et numéros sont retirés ; un choix déjà présent
              garde son effet.
            </DialogDescription>
          </DialogHeader>
          <Textarea
            aria-label="Liste de choix"
            rows={8}
            autoFocus
            value={pasted}
            onChange={(event) => setPasted(event.target.value)}
          />
          <DialogFooter className="items-center sm:justify-between">
            <span className="text-sm text-muted-foreground">
              {lines.length} choix{lines.length >= MAX_OPTIONS ? " (20 au plus)" : ""}
            </span>
            <Button
              disabled={lines.length === 0}
              onClick={() => {
                onReplace(lines);
                setPasting(false);
                setPasted("");
              }}
            >
              Remplacer les choix
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </fieldset>
  );
}
