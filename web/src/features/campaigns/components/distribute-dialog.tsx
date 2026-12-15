"use client";

import { SearchIcon, UsersIcon, UserIcon } from "lucide-react";
import { memo, useCallback, useDeferredValue, useMemo, useState } from "react";
import { toast } from "sonner";

import { Alert, AlertDescription } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { InputGroup, InputGroupAddon, InputGroupInput } from "@/components/ui/input-group";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { isApiError } from "@/lib/api/errors";
import { cn } from "@/lib/utils";

import { type AgentBase, type Allocation, type CampaignTeam, type DistributeMode, useDistribute } from "../api";
import { type AgentSort, distributionTargets, filterAgents, load, recipients, summarizePlan } from "../bases";

const MODES: { value: DistributeMode; label: string; hint: string }[] = [
  { value: "equal", label: "Parts égales", hint: "Chaque destinataire reçoit le même nombre de numéros." },
  { value: "balance", label: "Équilibrer", hint: "Les moins chargés reçoivent davantage, jusqu'à égaliser." },
];

type Tab = "teams" | "agents";
const ALL = "__all__";
const number = new Intl.NumberFormat("fr-FR");
const plural = (count: number, word: string) => `${number.format(count)} ${word}${count > 1 ? "s" : ""}`;

/** Ligne d'une longue liste : rendue seulement quand elle approche de l'écran (CSS, sans style inline). */
const ROW = "[content-visibility:auto] [contain-intrinsic-size:auto_2.75rem]";
/** Lignes affichées par palier : le DOM reste léger, la recherche trouve le reste. */
const PAGE = 100;

/**
 * Une ligne d'agent, mémoïsée : cocher un agent ne re-rend que sa ligne, pas le millier d'autres
 * (props primitives + `onPick` stable).
 */
const AgentRow = memo(function AgentRow({
  agent,
  checked,
  covered,
  onPick,
}: {
  agent: AgentBase;
  checked: boolean;
  covered: boolean;
  onPick: (ids: readonly string[], checked: boolean) => void;
}) {
  return (
    <li className={cn("flex items-center gap-3 px-3 py-2", ROW)}>
      <Checkbox
        id={`pick-${agent.id}`}
        checked={checked}
        disabled={covered}
        onCheckedChange={(value) => onPick([agent.id], value === true)}
      />
      <label htmlFor={`pick-${agent.id}`} className="flex min-w-0 flex-1 cursor-pointer items-center gap-3">
        <span className="min-w-0 flex-1">
          <span className="block truncate text-sm font-medium">{agent.name}</span>
          <span className="block truncate text-xs text-muted-foreground">
            {agent.username}
            {agent.team && ` · ${agent.team.name}`}
            {covered && " · inclus par son équipe"}
          </span>
        </span>
        <Badge variant="secondary" className="shrink-0 tabular-nums">
          {number.format(load(agent))} en cours
        </Badge>
      </label>
    </li>
  );
});

function Segmented<T extends string>({
  label,
  value,
  options,
  onChange,
}: {
  label: string;
  value: T;
  options: { value: T; label: React.ReactNode }[];
  onChange: (value: T) => void;
}) {
  return (
    <div role="radiogroup" aria-label={label} className="inline-flex rounded-md border bg-muted/50 p-0.5">
      {options.map((option) => (
        <button
          key={option.value}
          type="button"
          role="radio"
          aria-checked={value === option.value}
          onClick={() => onChange(option.value)}
          className={cn(
            "flex items-center gap-1.5 rounded px-3 py-1 text-sm font-medium transition-colors",
            "focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none",
            value === option.value ? "bg-background shadow-sm" : "text-muted-foreground hover:text-foreground",
          )}
        >
          {option.label}
        </button>
      ))}
    </div>
  );
}

function TeamList({
  teams,
  agents,
  selected,
  onToggle,
}: {
  teams: readonly CampaignTeam[];
  agents: readonly AgentBase[];
  selected: ReadonlySet<string>;
  onToggle: (id: string, checked: boolean) => void;
}) {
  // Charge par équipe calculée une fois (Map) : pas de parcours des agents à chaque ligne.
  const loadByTeam = useMemo(() => {
    const map = new Map<string, number>();
    for (const agent of agents) {
      if (agent.eligible && agent.team) map.set(agent.team.id, (map.get(agent.team.id) ?? 0) + load(agent));
    }
    return map;
  }, [agents]);

  if (teams.length === 0) {
    return <p className="p-4 text-sm text-muted-foreground">Aucune équipe n&apos;est affectée à cette campagne.</p>;
  }

  return (
    <ul className="divide-y" aria-label="Équipes">
      {teams.map((team) => {
        const empty = team.eligible === 0;
        return (
          <li key={team.id} className={cn("flex items-center gap-3 px-3 py-2.5", empty && "opacity-60")}>
            <Checkbox
              id={`team-${team.id}`}
              checked={selected.has(team.id)}
              disabled={empty}
              onCheckedChange={(checked) => onToggle(team.id, checked === true)}
            />
            <label
              htmlFor={`team-${team.id}`}
              className="flex flex-1 cursor-pointer items-center justify-between gap-3"
            >
              <span className="font-medium">{team.name}</span>
              <span className="text-xs text-muted-foreground tabular-nums">
                {empty
                  ? "aucun agent éligible"
                  : `${plural(team.eligible, "agent")} · ${number.format(loadByTeam.get(team.id) ?? 0)} en cours`}
              </span>
            </label>
          </li>
        );
      })}
    </ul>
  );
}

function AgentList({
  agents,
  teams,
  selectedTeams,
  picked,
  onPick,
}: {
  agents: readonly AgentBase[];
  teams: readonly CampaignTeam[];
  selectedTeams: ReadonlySet<string>;
  picked: ReadonlySet<string>;
  onPick: (ids: readonly string[], checked: boolean) => void;
}) {
  const [query, setQuery] = useState("");
  const [team, setTeam] = useState<string | null>(null);
  const [sort, setSort] = useState<AgentSort>("load");
  const [limit, setLimit] = useState(PAGE);
  // La saisie reste fluide : le filtrage d'un millier de lignes suit, sans bloquer la frappe.
  const deferredQuery = useDeferredValue(query);
  const visible = useMemo(
    () => filterAgents(agents, { query: deferredQuery, team, sort }),
    [agents, deferredQuery, team, sort],
  );
  const viaTeam = (agent: AgentBase) => agent.team !== null && selectedTeams.has(agent.team.id);
  const free = visible.filter((agent) => !viaTeam(agent));
  const allPicked = free.length > 0 && free.every((agent) => picked.has(agent.id));

  return (
    <div className="flex min-h-0 flex-1 flex-col">
      <div className="flex flex-wrap items-center gap-2 border-b p-2">
        <InputGroup className="min-w-48 flex-1">
          <InputGroupAddon>
            <SearchIcon />
          </InputGroupAddon>
          <InputGroupInput
            type="search"
            placeholder="Nom ou identifiant…"
            aria-label="Rechercher un agent"
            value={query}
            onChange={(event) => {
              setQuery(event.target.value);
              setLimit(PAGE);
            }}
          />
        </InputGroup>
        {teams.length > 1 && (
          <Select
            value={team ?? ALL}
            onValueChange={(value) => {
              setTeam(value === ALL ? null : value);
              setLimit(PAGE);
            }}
          >
            <SelectTrigger className="w-44" aria-label="Filtrer par équipe">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Toutes les équipes</SelectItem>
              {teams.map((item) => (
                <SelectItem key={item.id} value={item.id}>
                  {item.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        )}
        <Select value={sort} onValueChange={(value) => setSort(value as AgentSort)}>
          <SelectTrigger className="w-44" aria-label="Trier">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="load">Moins chargés</SelectItem>
            <SelectItem value="name">Nom (A → Z)</SelectItem>
          </SelectContent>
        </Select>
      </div>

      <div className="flex items-center justify-between gap-3 border-b px-3 py-1.5 text-xs text-muted-foreground">
        <span aria-live="polite">
          {plural(visible.length, "agent")} affiché{visible.length > 1 ? "s" : ""}
        </span>
        {free.length > 0 && (
          <button
            type="button"
            className="font-medium text-primary hover:underline"
            onClick={() =>
              onPick(
                free.map((agent) => agent.id),
                !allPicked,
              )
            }
          >
            {allPicked ? "Décocher" : "Cocher"}{" "}
            {free.length === 1 ? "l'agent affiché" : `les ${number.format(free.length)} agents affichés`}
          </button>
        )}
      </div>

      {visible.length === 0 ? (
        <p className="p-6 text-center text-sm text-muted-foreground">Aucun agent ne correspond à cette recherche.</p>
      ) : (
        <div className="min-h-0 flex-1 overflow-y-auto">
          <ul className="divide-y" aria-label="Agents">
            {visible.slice(0, limit).map((agent) => {
              const covered = viaTeam(agent);
              return (
                <AgentRow
                  key={agent.id}
                  agent={agent}
                  covered={covered}
                  checked={covered || picked.has(agent.id)}
                  onPick={onPick}
                />
              );
            })}
          </ul>
          {visible.length > limit && (
            <div className="flex items-center justify-center gap-3 border-t p-2 text-xs text-muted-foreground">
              <span>
                {number.format(limit)} sur {number.format(visible.length)} — affinez la recherche ou
              </span>
              <Button variant="outline" size="sm" onClick={() => setLimit((current) => current + PAGE)}>
                Afficher {Math.min(PAGE, visible.length - limit)} de plus
              </Button>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

function PlanPreview({ plan, unassigned }: { plan: readonly Allocation[]; unassigned: number }) {
  const summary = summarizePlan(plan);
  const rows = useMemo(() => [...plan].filter((row) => row.count > 0).sort((a, b) => b.count - a.count), [plan]);

  return (
    <div className="grid gap-2 rounded-md border bg-muted/40 p-3 text-sm" role="status">
      <p>
        <span className="font-medium">{plural(summary.total, "numéro")}</span> pour{" "}
        <span className="font-medium">{plural(summary.receiving, "agent")}</span>
        {summary.receiving > 0 &&
          (summary.min === summary.max
            ? ` : ${number.format(summary.min)} chacun.`
            : ` : de ${number.format(summary.min)} à ${number.format(summary.max)} chacun.`)}
      </p>
      {summary.idle > 0 && (
        <p className="text-muted-foreground">
          {plural(summary.idle, "agent")} ne reçoi{summary.idle > 1 ? "vent" : "t"} rien
          {summary.total < unassigned ? "." : " : moins de numéros que de destinataires, ou déjà les plus chargés."}
        </p>
      )}
      {rows.length > 0 && (
        <details>
          <summary className="cursor-pointer text-muted-foreground hover:text-foreground">
            Détail par agent ({number.format(rows.length)})
          </summary>
          <ul className="mt-2 grid max-h-40 gap-1 overflow-y-auto pr-1">
            {rows.map((row) => (
              <li key={row.agent_id} className={cn("flex justify-between gap-3", ROW)}>
                <span className="truncate">{row.name}</span>
                <span className="tabular-nums">+{number.format(row.count)}</span>
              </li>
            ))}
          </ul>
        </details>
      )}
    </div>
  );
}

/**
 * Répartir les numéros non attribués (US-B2) — pensé pour un millier d'agents : sélection par
 * équipe (tous ses membres éligibles) et/ou agent par agent (recherche, filtre, tri par charge),
 * aperçu résumé obligatoire avant confirmation.
 */
export function DistributeDialog({
  campaignId,
  agents,
  teams,
  unassigned,
  open,
  onOpenChange,
}: {
  campaignId: string;
  agents: readonly AgentBase[];
  teams: readonly CampaignTeam[];
  unassigned: number;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const distribute = useDistribute(campaignId);
  const eligibleCount = useMemo(() => agents.filter((agent) => agent.eligible).length, [agents]);
  const [mode, setMode] = useState<DistributeMode>("equal");
  const [tab, setTab] = useState<Tab>(teams.length > 1 ? "teams" : "agents");
  const [selectedTeams, setSelectedTeams] = useState<ReadonlySet<string>>(new Set());
  const [picked, setPicked] = useState<ReadonlySet<string>>(new Set());
  const [plan, setPlan] = useState<Allocation[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  const chosen = useMemo(() => recipients(agents, selectedTeams, picked), [agents, selectedTeams, picked]);

  // Tout changement invalide l'aperçu : on ne confirme jamais un plan qui n'est plus celui affiché.
  const change = (patch: () => void) => {
    patch();
    setPlan(null);
    setError(null);
  };
  const toggleTeam = useCallback((id: string, checked: boolean) => {
    setSelectedTeams((current) => {
      const next = new Set(current);
      if (checked) next.add(id);
      else next.delete(id);
      return next;
    });
    setPlan(null);
    setError(null);
  }, []);
  const pick = useCallback((ids: readonly string[], checked: boolean) => {
    setPicked((current) => {
      const next = new Set(current);
      for (const id of ids) {
        if (checked) next.add(id);
        else next.delete(id);
      }
      return next;
    });
    setPlan(null);
    setError(null);
  }, []);
  const reset = () =>
    change(() => {
      setSelectedTeams(new Set());
      setPicked(new Set());
    });

  const run = async (dryRun: boolean) => {
    if (chosen.length === 0) return setError("Choisissez au moins une équipe ou un agent.");
    try {
      const targets = distributionTargets(agents, selectedTeams, picked);
      const result = await distribute.mutateAsync({ ...targets, mode, dry_run: dryRun });
      if (dryRun) return setPlan(result.allocations);

      const total = result.allocations.reduce((sum, row) => sum + row.count, 0);
      toast.success(
        `${plural(total, "numéro")} réparti${total > 1 ? "s" : ""} entre ${plural(chosen.length, "agent")}.`,
      );
      reset();
      onOpenChange(false);
    } catch (cause) {
      setError(
        isApiError(cause)
          ? (cause.firstFieldError("teams") ?? cause.firstFieldError("agents") ?? cause.detail ?? cause.message)
          : "Répartition impossible.",
      );
    }
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (distribute.isPending) return;
        if (!next) reset();
        onOpenChange(next);
      }}
    >
      <DialogContent className="flex max-h-[min(46rem,90dvh)] flex-col gap-4 sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Répartir {plural(unassigned, "numéro")}</DialogTitle>
          <DialogDescription>
            Numéros non attribués uniquement : les bases déjà attribuées ne bougent pas.
          </DialogDescription>
        </DialogHeader>

        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
          <Segmented
            label="Mode de répartition"
            value={mode}
            options={MODES}
            onChange={(value) => change(() => setMode(value))}
          />
          <p className="text-xs text-muted-foreground">{MODES.find((item) => item.value === mode)?.hint}</p>
        </div>

        <div className="flex min-h-40 flex-1 flex-col overflow-hidden rounded-md border">
          <div className="flex items-center justify-between gap-3 border-b bg-muted/30 p-2">
            <Segmented
              label="Choisir par"
              value={tab}
              onChange={setTab}
              options={[
                {
                  value: "teams",
                  label: (
                    <>
                      <UsersIcon className="size-3.5" aria-hidden /> Équipes
                      {selectedTeams.size > 0 && (
                        <Badge className="h-4 px-1.5 tabular-nums">{selectedTeams.size}</Badge>
                      )}
                    </>
                  ),
                },
                {
                  value: "agents",
                  label: (
                    <>
                      <UserIcon className="size-3.5" aria-hidden /> Agents
                      {picked.size > 0 && <Badge className="h-4 px-1.5 tabular-nums">{picked.size}</Badge>}
                    </>
                  ),
                },
              ]}
            />
            <span className="text-xs text-muted-foreground tabular-nums">
              {plural(eligibleCount, "agent")} éligible{eligibleCount > 1 ? "s" : ""}
            </span>
          </div>
          {eligibleCount === 0 ? (
            <p className="p-4 text-sm text-destructive">
              Aucun agent éligible : ajoutez des agents actifs, autorisés à appeler, aux équipes de la campagne.
            </p>
          ) : tab === "teams" ? (
            <div className="min-h-0 flex-1 overflow-y-auto">
              <TeamList teams={teams} agents={agents} selected={selectedTeams} onToggle={toggleTeam} />
            </div>
          ) : (
            <AgentList agents={agents} teams={teams} selectedTeams={selectedTeams} picked={picked} onPick={pick} />
          )}
        </div>

        {plan && <PlanPreview plan={plan} unassigned={unassigned} />}

        {error && (
          <Alert variant="destructive">
            <AlertDescription>{error}</AlertDescription>
          </Alert>
        )}

        <DialogFooter className="items-center sm:justify-between">
          <p className="text-sm tabular-nums" aria-live="polite">
            <span className="font-medium">{plural(chosen.length, "destinataire")}</span>
            {chosen.length > 0 && (
              <button
                type="button"
                className="ml-2 text-xs text-muted-foreground hover:text-foreground hover:underline"
                onClick={reset}
              >
                Tout effacer
              </button>
            )}
          </p>
          <div className="flex gap-2">
            <Button variant="outline" disabled={distribute.isPending} onClick={() => onOpenChange(false)}>
              Annuler
            </Button>
            {plan ? (
              <Button disabled={distribute.isPending} onClick={() => void run(false)}>
                {distribute.isPending && <Spinner data-icon="inline-start" />}
                Confirmer la répartition
              </Button>
            ) : (
              <Button disabled={distribute.isPending || chosen.length === 0} onClick={() => void run(true)}>
                {distribute.isPending && <Spinner data-icon="inline-start" />}
                Voir l&apos;aperçu
              </Button>
            )}
          </div>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
