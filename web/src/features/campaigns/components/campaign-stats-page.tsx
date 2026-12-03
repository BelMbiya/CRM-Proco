"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertCircleIcon,
  ChartColumnIcon,
  PhoneCallIcon,
  PhoneIncomingIcon,
  PhoneOffIcon,
  SearchIcon,
  ThumbsDownIcon,
  ThumbsUpIcon,
  TimerIcon,
  XIcon,
} from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useMemo, useState } from "react";

import { DailyBarsChart } from "@/components/charts/daily-bars-chart";
import { StatTile } from "@/components/data/stat-tile";
import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { InputGroup, InputGroupAddon, InputGroupButton, InputGroupInput } from "@/components/ui/input-group";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { PeriodPicker } from "@/features/activity/components/period-picker";
import { meQuery } from "@/features/auth/api";
import { BarList } from "@/features/dashboard/components/bar-list";
import { teamsQuery } from "@/features/tickets/api";
import { can } from "@/lib/auth/permissions";
import { formatDuration } from "@/lib/format/date";

import { campaignStatsQuery, campaignsQuery } from "../api";
import { OUTCOMES } from "../call";
import {
  type AgentStatsRow,
  type CampaignStatsRow,
  type StatsFilters,
  formatRate,
  matchesSearch,
  parseStatsFilters,
  rate,
  toStatsSearchParams,
} from "../stats";

import { CampaignStatusBadge } from "./campaign-status-badge";
import { StatsExportMenu } from "./stats-export-menu";
import { type StatsColumn, StatsTable } from "./stats-table";

const ALL = "all";
const dayFormat = new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "long" });
const day = (value: string) => dayFormat.format(new Date(`${value}T12:00:00`));

/** Colonnes communes aux deux tableaux : mêmes définitions, mêmes chiffres. */
type Counts = Pick<
  AgentStatsRow,
  "calls" | "reached" | "completed" | "refused" | "unreached" | "average_duration_seconds"
>;
const COMMON: StatsColumn<Counts>[] = [
  { key: "calls", label: "Appels", hint: "Appels enregistrés sur la période", value: (row) => row.calls },
  {
    key: "reached",
    label: "Joints",
    hint: "Le client a répondu : abouti, refus, rappel ou hors cible",
    value: (row) => row.reached,
  },
  { key: "completed", label: "Aboutis", hint: "Entretiens menés à terme", value: (row) => row.completed },
  {
    key: "rate",
    label: "Taux",
    hint: "Entretiens aboutis sur appels passés",
    value: (row) => rate(row.completed, row.calls),
    render: (row) => formatRate(row.completed, row.calls),
  },
  { key: "refused", label: "Refus", hint: "Le client a refusé", value: (row) => row.refused },
  { key: "unreached", label: "Non joints", hint: "Pas de réponse, occupé, messagerie", value: (row) => row.unreached },
  {
    key: "average",
    label: "Durée moy.",
    hint: "Temps moyen passé sur la fiche d'appel",
    value: (row) => (row.calls === 0 ? null : row.average_duration_seconds),
    render: (row) => formatDuration(row.average_duration_seconds),
  },
];

const PROGRESS: StatsColumn<CampaignStatsRow> = {
  key: "progress",
  label: "Liste traitée",
  hint: "Contacts définitivement traités sur la liste entière, aujourd'hui",
  value: (row) => (row.contacts ? rate(row.contacts.done, row.contacts.total) : null),
  render: (row) =>
    row.contacts && (
      <>
        {formatRate(row.contacts.done, row.contacts.total)}{" "}
        <span className="text-xs text-muted-foreground">
          ({row.contacts.done}/{row.contacts.total})
        </span>
      </>
    ),
};

const AGENT_COLUMNS: StatsColumn<AgentStatsRow>[] = [
  ...COMMON,
  {
    key: "talk",
    label: "Temps total",
    hint: "Temps passé sur les fiches d'appel",
    value: (row) => row.talk_seconds,
    render: (row) => formatDuration(row.talk_seconds),
  },
  {
    key: "campaigns",
    label: "Campagnes",
    hint: "Campagnes sur lesquelles l'agent a appelé",
    value: (row) => row.campaigns,
  },
];

/**
 * Statistiques des campagnes d'appels (US-3.10) : vue d'ensemble, par campagne, par agent. Un clic
 * sur une campagne ou un agent filtre toute la page ; un agent n'y voit que ses propres appels
 * (imposé par l'API).
 */
export function CampaignStatsPage() {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const filters = useMemo(() => parseStatsFilters(new URLSearchParams(searchParams.toString())), [searchParams]);
  const { data: user } = useQuery(meQuery);
  const manages = can(user, "campaigns.manage");
  const stats = useQuery(campaignStatsQuery(filters));
  // Agents proposés : ceux qui ont appelé avec les mêmes filtres, sans celui de l'agent (même requête
  // en cache quand aucun agent n'est choisi).
  const everyone = useQuery({ ...campaignStatsQuery({ ...filters, agent: null }), enabled: manages });
  const campaigns = useQuery(campaignsQuery(null));
  const teams = useQuery({ ...teamsQuery, enabled: manages });

  // Le texte cherché (souvent un nom) reste dans la page : ni dans l'URL, ni envoyé au serveur.
  const [search, setSearch] = useState("");

  const setFilters = (patch: Partial<StatsFilters>) => {
    const query = toStatsSearchParams({ ...filters, ...patch }).toString();
    router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
  };

  const data = stats.data;
  // Campagnes proposées : celles que l'utilisateur voit, plus celles présentes dans ses chiffres (terminées).
  const choices = new Map([
    ...(campaigns.data ?? []).map((campaign) => [campaign.id, campaign.name] as const),
    ...(data?.campaigns ?? []).map((campaign) => [campaign.id, campaign.name] as const),
  ]);
  const agentChoices = new Map(
    (everyone.data?.agents ?? [])
      .map((agent) => [agent.id, agent.name] as const)
      .sort((a, b) => a[1].localeCompare(b[1], "fr")),
  );
  // Agent choisi sans appel sur la période : il reste affiché, donc retirable.
  if (filters.agent && !agentChoices.has(filters.agent)) {
    agentChoices.set(filters.agent, everyone.isPending ? "Chargement…" : "Agent sélectionné");
  }

  const campaignRows = (data?.campaigns ?? []).filter((row) => matchesSearch(row.name, search));
  const agentRows = manages
    ? (data?.agents ?? []).filter((row) => matchesSearch(`${row.name} ${row.team?.name ?? ""}`, search))
    : [];
  const searchable = data !== undefined && data.campaigns.length + (manages ? data.agents.length : 0) > 1;
  // Pilotage : droit d'export ; agent : toujours, mais ses seuls chiffres (imposé par l'API).
  const canExport = user !== undefined && (!manages || can(user, "campaigns.export"));
  const searchLabel = manages ? "Rechercher un agent ou une campagne" : "Rechercher une campagne";
  const multiDay = data !== undefined && data.period.from !== data.period.to;

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      <PageHeader
        title={manages ? "Statistiques des campagnes" : "Mes statistiques d'appels"}
        description={
          data
            ? data.period.from === data.period.to
              ? `Le ${day(data.period.from)}.`
              : `Du ${day(data.period.from)} au ${day(data.period.to)}.`
            : "Appels de campagne."
        }
        actions={
          <>
            <PeriodPicker
              key={`${filters.period}-${filters.from}-${filters.to}`}
              filters={filters}
              onChange={setFilters}
            />
            {canExport && (
              <StatsExportMenu
                filters={filters}
                scope={{
                  campaign: filters.campaign ? (choices.get(filters.campaign) ?? "—") : null,
                  team: filters.team ? (teams.data?.find((team) => team.id === filters.team)?.name ?? "—") : null,
                  agent: manages
                    ? filters.agent
                      ? (agentChoices.get(filters.agent) ?? "—")
                      : null
                    : (user?.name ?? null),
                  steering: manages,
                }}
                disabled={!data || stats.isPlaceholderData || data.totals.calls === 0}
              />
            )}
          </>
        }
      />

      <div className="flex flex-wrap items-center gap-2">
        <Select
          value={filters.campaign ?? ALL}
          onValueChange={(value) => setFilters({ campaign: value === ALL ? null : value })}
        >
          <SelectTrigger className="w-72 max-w-full" aria-label="Campagne">
            <SelectValue placeholder="Campagne" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>Toutes les campagnes</SelectItem>
            {[...choices].map(([id, name]) => (
              <SelectItem key={id} value={id}>
                {name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {manages && (teams.data?.length ?? 0) > 1 && (
          <Select
            value={filters.team ?? ALL}
            onValueChange={(value) => setFilters({ team: value === ALL ? null : value })}
          >
            <SelectTrigger className="w-48" aria-label="Équipe">
              <SelectValue placeholder="Équipe" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Toutes les équipes</SelectItem>
              {teams.data?.map((team) => (
                <SelectItem key={team.id} value={team.id}>
                  {team.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        )}
        {manages && (
          <Select
            value={filters.agent ?? ALL}
            onValueChange={(value) => setFilters({ agent: value === ALL ? null : value })}
          >
            <SelectTrigger className="w-56" aria-label="Agent">
              <SelectValue placeholder="Agent" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Tous les agents</SelectItem>
              {[...agentChoices].map(([id, name]) => (
                <SelectItem key={id} value={id}>
                  {name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        )}
        {(filters.campaign || filters.team || filters.agent) && (
          <Button variant="ghost" onClick={() => setFilters({ campaign: null, team: null, agent: null })}>
            <XIcon data-icon="inline-start" />
            Réinitialiser
          </Button>
        )}
      </div>

      {stats.isError && !data ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>
            Impossible de charger les statistiques.{" "}
            <button type="button" className="underline underline-offset-2" onClick={() => void stats.refetch()}>
              Réessayer
            </button>
          </AlertDescription>
        </Alert>
      ) : (
        <>
          <section
            aria-label="Vue d'ensemble"
            className="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-6"
            aria-busy={!data}
          >
            {data ? (
              <>
                <StatTile
                  label="Appels"
                  value={data.totals.calls}
                  icon={PhoneCallIcon}
                  hint={
                    manages
                      ? `${data.totals.agents} agent${data.totals.agents > 1 ? "s" : ""}, ${data.totals.campaigns} campagne${data.totals.campaigns > 1 ? "s" : ""}`
                      : `${data.totals.campaigns} campagne${data.totals.campaigns > 1 ? "s" : ""}`
                  }
                />
                <StatTile
                  label="Joints"
                  value={data.totals.reached}
                  icon={PhoneIncomingIcon}
                  hint={`${formatRate(data.totals.reached, data.totals.calls)} des appels`}
                />
                <StatTile
                  label="Aboutis"
                  value={data.totals.completed}
                  icon={ThumbsUpIcon}
                  hint={`${formatRate(data.totals.completed, data.totals.calls)} des appels`}
                />
                <StatTile
                  label="Refus"
                  value={data.totals.refused}
                  icon={ThumbsDownIcon}
                  hint={`${formatRate(data.totals.refused, data.totals.calls)} des appels`}
                />
                <StatTile
                  label="Non joints"
                  value={data.totals.unreached}
                  icon={PhoneOffIcon}
                  hint="Pas de réponse, occupé, messagerie"
                />
                <StatTile
                  label="Durée moyenne"
                  value={data.totals.calls === 0 ? "—" : formatDuration(data.totals.average_duration_seconds)}
                  icon={TimerIcon}
                  hint={`${formatDuration(data.totals.talk_seconds)} au total`}
                />
              </>
            ) : (
              Array.from({ length: 6 }, (_, index) => <Skeleton key={index} className="h-28 rounded-xl" />)
            )}
          </section>

          {data && data.totals.calls > 0 && (
            <div className="grid gap-4 lg:grid-cols-5">
              {multiDay && (
                <Card className="lg:col-span-3">
                  <CardHeader>
                    <CardTitle className="text-base">Jour par jour</CardTitle>
                  </CardHeader>
                  <CardContent>
                    <DailyBarsChart
                      daily={data.daily}
                      label="Appels passés et entretiens aboutis par jour"
                      series={[
                        { key: "calls", label: "Appels", unit: ["appel", "appels"] },
                        { key: "completed", label: "Aboutis", unit: ["abouti", "aboutis"] },
                      ]}
                    />
                  </CardContent>
                </Card>
              )}
              <Card className={multiDay ? "lg:col-span-2" : "lg:col-span-5"}>
                <CardHeader>
                  <CardTitle className="text-base">Issues des appels</CardTitle>
                </CardHeader>
                <CardContent>
                  <BarList
                    items={OUTCOMES.map((outcome) => ({
                      key: outcome.value,
                      label: outcome.label,
                      value: data.outcomes[outcome.value] ?? 0,
                    })).sort((a, b) => b.value - a.value)}
                  />
                </CardContent>
              </Card>
            </div>
          )}

          {data && data.totals.calls === 0 && (
            <Empty className="border bg-card">
              <EmptyHeader>
                <EmptyMedia variant="icon">
                  <ChartColumnIcon />
                </EmptyMedia>
                <EmptyTitle>Aucun appel</EmptyTitle>
                <EmptyDescription>Aucun appel sur cette période avec ces filtres.</EmptyDescription>
              </EmptyHeader>
            </Empty>
          )}

          {searchable && (
            <InputGroup className="max-w-md">
              <InputGroupAddon>
                <SearchIcon aria-hidden />
              </InputGroupAddon>
              <InputGroupInput
                type="search"
                autoComplete="off"
                aria-label={searchLabel}
                placeholder={`${searchLabel}…`}
                className="[&::-webkit-search-cancel-button]:hidden"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                onKeyDown={(event) => {
                  if (event.key === "Escape") setSearch("");
                }}
              />
              {search !== "" && (
                <InputGroupAddon align="inline-end">
                  <InputGroupButton size="icon-xs" aria-label="Effacer la recherche" onClick={() => setSearch("")}>
                    <XIcon />
                  </InputGroupButton>
                </InputGroupAddon>
              )}
            </InputGroup>
          )}

          {searchable && campaignRows.length + agentRows.length === 0 && (
            <p role="status" className="text-sm text-muted-foreground">
              Aucun résultat pour « {search.trim()} ».
            </p>
          )}

          {!data ? (
            <Skeleton className="h-64 w-full rounded-lg" />
          ) : (
            campaignRows.length > 0 && (
              <section className="grid gap-3" aria-labelledby="stats-campaigns">
                <h2 id="stats-campaigns" className="text-lg font-semibold tracking-tight">
                  Par campagne
                </h2>
                <StatsTable
                  rows={campaignRows}
                  nameLabel="Campagne"
                  columns={manages ? [...COMMON, PROGRESS] : COMMON}
                  renderName={(row) => (
                    <div className="grid justify-items-start gap-1">
                      <button
                        type="button"
                        title="Filtrer sur cette campagne"
                        onClick={() => setFilters({ campaign: row.id })}
                        className="rounded-sm text-left font-medium whitespace-normal outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                      >
                        {row.name}
                      </button>
                      <span className="flex items-center gap-2 text-xs text-muted-foreground">
                        <CampaignStatusBadge status={row.status} />
                        {manages && (
                          <Link href={`/campagnes/${row.id}`} className="underline-offset-2 hover:underline">
                            Résultats détaillés
                          </Link>
                        )}
                      </span>
                    </div>
                  )}
                />
              </section>
            )
          )}

          {agentRows.length > 0 && (
            <section className="grid gap-3" aria-labelledby="stats-agents">
              <h2 id="stats-agents" className="text-lg font-semibold tracking-tight">
                Par agent
              </h2>
              <StatsTable
                rows={agentRows}
                nameLabel="Agent"
                columns={AGENT_COLUMNS}
                renderName={(row) => (
                  <div className="grid justify-items-start">
                    <button
                      type="button"
                      title="Filtrer sur cet agent"
                      onClick={() => setFilters({ agent: row.id })}
                      className="rounded-sm text-left font-medium outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                    >
                      {row.name}
                    </button>
                    <span className="text-xs text-muted-foreground">{row.team?.name ?? "Sans équipe"}</span>
                  </div>
                )}
              />
            </section>
          )}
        </>
      )}
    </div>
  );
}
