"use client";

import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { cn } from "@/lib/utils";

import type { AgentBase } from "../api";
import type { AssignmentMode } from "../bases";

export type AssignmentChoice = { mode: AssignmentMode; agents: string[] };

const MODES: { value: AssignmentMode; label: string; hint: string }[] = [
  { value: "none", label: "Ne pas attribuer", hint: "Les numéros restent non attribués : personne ne les appelle." },
  { value: "agent", label: "Attribuer à un agent", hint: "Tous les numéros entrent dans la base d'un seul agent." },
  { value: "distribute", label: "Répartir", hint: "Parts égales entre les agents cochés." },
];

/**
 * Choix de l'attribution des numéros ajoutés (US-B3, B4). Seuls les agents éligibles sont proposés
 * (actifs, autorisés à appeler, dans les équipes de la campagne) : le serveur le revérifie.
 * Une colonne « Agent » dans le fichier reste prioritaire sur ce choix.
 */
export function AssignmentPicker({
  agents,
  value,
  onChange,
  allowNone = true,
}: {
  agents: readonly AgentBase[];
  value: AssignmentChoice;
  onChange: (value: AssignmentChoice) => void;
  allowNone?: boolean;
}) {
  const eligible = agents.filter((agent) => agent.eligible);
  const modes = allowNone ? MODES : MODES.filter((mode) => mode.value !== "none");

  return (
    <fieldset className="grid gap-3">
      <legend className="mb-2 text-sm font-medium">Attribution</legend>
      <div role="radiogroup" aria-label="Attribution" className="grid gap-1.5">
        {modes.map((mode) => {
          const checked = value.mode === mode.value;
          return (
            <button
              key={mode.value}
              type="button"
              role="radio"
              aria-checked={checked}
              onClick={() =>
                onChange({ mode: mode.value, agents: mode.value === "agent" ? value.agents.slice(0, 1) : value.agents })
              }
              className={cn(
                "flex items-start gap-3 rounded-md border px-3 py-2 text-left text-sm transition-colors",
                "focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none",
                checked ? "border-primary bg-primary/5" : "hover:bg-muted/60",
              )}
            >
              <span
                aria-hidden
                className={cn(
                  "mt-0.5 grid size-4 shrink-0 place-items-center rounded-full border",
                  checked ? "border-primary" : "border-muted-foreground/40",
                )}
              >
                {checked && <span className="size-2 rounded-full bg-primary" />}
              </span>
              <span className="grid gap-0.5">
                <span className="font-medium">{mode.label}</span>
                <span className="text-xs text-muted-foreground">{mode.hint}</span>
              </span>
            </button>
          );
        })}
      </div>

      {value.mode !== "none" && eligible.length === 0 && (
        <p className="text-sm text-destructive">
          Aucun agent éligible : ajoutez des agents actifs aux équipes de la campagne.
        </p>
      )}

      {value.mode === "agent" && eligible.length > 0 && (
        <Select value={value.agents[0] ?? ""} onValueChange={(id) => onChange({ mode: "agent", agents: [id] })}>
          <SelectTrigger aria-label="Agent" className="w-full">
            <SelectValue placeholder="Choisir un agent…" />
          </SelectTrigger>
          <SelectContent>
            {eligible.map((agent) => (
              <SelectItem key={agent.id} value={agent.id}>
                {agent.name} <span className="text-muted-foreground">· {agent.username}</span>
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      )}

      {value.mode === "distribute" && eligible.length > 0 && (
        <AgentChecklist
          agents={eligible}
          selected={value.agents}
          onChange={(ids) => onChange({ ...value, agents: ids })}
        />
      )}
    </fieldset>
  );
}

/** Liste d'agents à cocher (répartition), avec leur charge actuelle pour équilibrer à l'œil. */
export function AgentChecklist({
  agents,
  selected,
  onChange,
}: {
  agents: readonly AgentBase[];
  selected: readonly string[];
  onChange: (ids: string[]) => void;
}) {
  const all = selected.length === agents.length;

  return (
    <div className="grid max-h-56 gap-1 overflow-y-auto rounded-md border p-2" role="group" aria-label="Agents">
      <div className="flex items-center justify-between px-1 pb-1 text-xs text-muted-foreground">
        <span>
          {selected.length} agent{selected.length > 1 ? "s" : ""} sur {agents.length}
        </span>
        <button
          type="button"
          className="font-medium text-primary hover:underline"
          onClick={() => onChange(all ? [] : agents.map((agent) => agent.id))}
        >
          {all ? "Tout décocher" : "Tout cocher"}
        </button>
      </div>
      {agents.map((agent) => (
        <div key={agent.id} className="flex items-center gap-2 rounded px-1 py-1 hover:bg-muted/60">
          <Checkbox
            id={`agent-${agent.id}`}
            checked={selected.includes(agent.id)}
            onCheckedChange={(checked) =>
              onChange(checked === true ? [...selected, agent.id] : selected.filter((id) => id !== agent.id))
            }
          />
          <Label htmlFor={`agent-${agent.id}`} className="flex flex-1 justify-between gap-2 font-normal">
            <span>{agent.name}</span>
            <span className="text-xs text-muted-foreground tabular-nums">
              {agent.remaining + agent.callbacks} en cours
            </span>
          </Label>
        </div>
      ))}
    </div>
  );
}
