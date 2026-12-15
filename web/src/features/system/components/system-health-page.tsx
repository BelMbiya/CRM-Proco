"use client";

import { useQuery } from "@tanstack/react-query";
import {
  ActivityIcon,
  ArchiveIcon,
  CircleAlertIcon,
  CircleCheckIcon,
  CircleXIcon,
  ClockIcon,
  DatabaseIcon,
  HardDriveIcon,
  type LucideIcon,
  RadioIcon,
  RefreshCwIcon,
  WorkflowIcon,
} from "lucide-react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useMemo } from "react";

import { TimeSeriesChart } from "@/components/charts/time-series-chart";
import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { isApiError } from "@/lib/api/errors";
import { formatDateTime, formatRelative } from "@/lib/format/date";
import { cn } from "@/lib/utils";

import { systemHealthQuery } from "../api";
import {
  type HealthCheck,
  type HealthStatus,
  RANGES,
  STATUS_LABELS,
  type SystemHealth,
  type SystemRange,
  detail,
  formatBytes,
  isBoolean,
  isNumber,
  isRecord,
  isString,
  overallMessage,
  parseRange,
  toRangeSearchParams,
} from "../model";

const CHECK_ICONS: Record<HealthCheck["key"], LucideIcon> = {
  database: DatabaseIcon,
  queues: WorkflowIcon,
  scheduler: ClockIcon,
  backups: ArchiveIcon,
  disk: HardDriveIcon,
  realtime: RadioIcon,
};

const STATUS_STYLES: Record<HealthStatus, { icon: LucideIcon; text: string; chip: string }> = {
  ok: { icon: CircleCheckIcon, text: "text-success", chip: "bg-success/10 text-success" },
  warning: {
    icon: CircleAlertIcon,
    text: "text-warning-foreground dark:text-warning",
    chip: "bg-warning/15 text-warning-foreground dark:text-warning",
  },
  critical: { icon: CircleXIcon, text: "text-destructive", chip: "bg-destructive/10 text-destructive" },
};

function useRange(): [SystemRange, (range: SystemRange) => void] {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const range = useMemo(() => parseRange(new URLSearchParams(searchParams.toString())), [searchParams]);

  const update = useCallback(
    (next: SystemRange) => {
      const query = toRangeSearchParams(next).toString();
      router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
    },
    [pathname, router],
  );

  return [range, update];
}

/** État lisible sans la couleur : icône + libellé. */
function StatusChip({ status }: { status: HealthStatus }) {
  const style = STATUS_STYLES[status];
  const Icon = style.icon;

  return (
    <span className={cn("inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium", style.chip)}>
      <Icon className="size-3.5" aria-hidden />
      {STATUS_LABELS[status]}
    </span>
  );
}

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="flex items-baseline justify-between gap-3 text-sm">
      <dt className="text-muted-foreground">{label}</dt>
      <dd className="text-right font-medium tabular-nums">{children}</dd>
    </div>
  );
}

function CheckFacts({ check }: { check: HealthCheck }) {
  switch (check.key) {
    case "database": {
      const latency = detail(check, "latency_ms", isNumber);
      return latency === null ? null : <Fact label="Latence">{latency.toLocaleString("fr-FR")} ms</Fact>;
    }
    case "queues": {
      const depth = detail(check, "depth", isRecord) ?? {};
      const failed = detail(check, "failed_last_24h", isNumber) ?? 0;
      return (
        <>
          {Object.entries(depth).map(([queue, size]) => (
            <Fact key={queue} label={`File « ${queue} »`}>
              {isNumber(size) ? size : "—"}
            </Fact>
          ))}
          <Fact label="Échecs (24 h)">{failed}</Fact>
        </>
      );
    }
    case "scheduler": {
      const heartbeat = detail(check, "last_heartbeat", isString);
      return <Fact label="Dernier passage">{heartbeat ? formatRelative(heartbeat) : "jamais"}</Fact>;
    }
    case "backups": {
      const last = detail(check, "last_backup", isRecord);
      const verify = detail(check, "last_verify", isRecord);
      const offsite = detail(check, "offsite", isBoolean);
      return (
        <>
          <Fact label="Dernière sauvegarde">{isString(last?.at) ? formatDateTime(last.at) : "aucune"}</Fact>
          {isNumber(last?.size_bytes) && <Fact label="Taille">{formatBytes(last.size_bytes)}</Fact>}
          <Fact label="Restauration d'essai">
            {isString(verify?.at)
              ? `${verify.status === "succeeded" ? "réussie" : "échouée"}, ${formatRelative(verify.at)}`
              : "jamais"}
          </Fact>
          <Fact label="Copie hors site">{offsite ? "oui" : "non"}</Fact>
        </>
      );
    }
    case "disk": {
      const free = detail(check, "free_percent", isNumber);
      return free === null ? null : (
        <div className="grid gap-1.5">
          <Fact label="Espace libre">{free.toLocaleString("fr-FR")} %</Fact>
          <div
            className="h-1.5 overflow-hidden rounded-full bg-muted"
            role="meter"
            aria-label="Espace disque utilisé"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Math.round(100 - free)}
          >
            <div
              className={cn(
                "h-full rounded-full",
                check.status === "ok" ? "bg-success" : check.status === "warning" ? "bg-warning" : "bg-destructive",
                // Largeur par classes (CSP stricte : aucun style en ligne).
                DISK_WIDTHS[Math.min(10, Math.max(0, Math.round((100 - free) / 10)))],
              )}
            />
          </div>
        </div>
      );
    }
    default:
      return null;
  }
}

const DISK_WIDTHS = [
  "w-0",
  "w-1/10",
  "w-2/10",
  "w-3/10",
  "w-4/10",
  "w-5/10",
  "w-6/10",
  "w-7/10",
  "w-8/10",
  "w-9/10",
  "w-full",
];

function CheckCard({ check }: { check: HealthCheck }) {
  const Icon = CHECK_ICONS[check.key];

  return (
    <Card size="sm" className={cn("h-full", check.status === "critical" && "ring-1 ring-destructive/40")}>
      <CardHeader className="gap-2">
        <div className="flex items-center justify-between gap-2">
          <CardTitle className="flex items-center gap-2 text-base">
            <Icon className="size-4 text-muted-foreground" aria-hidden />
            {check.label}
          </CardTitle>
          <StatusChip status={check.status} />
        </div>
        <CardDescription className={cn(check.status !== "ok" && STATUS_STYLES[check.status].text)}>
          {check.summary}
        </CardDescription>
      </CardHeader>
      <CardContent>
        <dl className="grid gap-1.5">
          <CheckFacts check={check} />
        </dl>
      </CardContent>
    </Card>
  );
}

function OverallBanner({ health }: { health: SystemHealth }) {
  const style = STATUS_STYLES[health.status];
  const Icon = style.icon;

  return (
    <Alert
      variant={health.status === "critical" ? "destructive" : "default"}
      className={cn(health.status === "warning" && "border-warning/50")}
    >
      <Icon className={style.text} aria-hidden />
      <AlertTitle>
        {health.status === "ok"
          ? "Système opérationnel"
          : health.status === "warning"
            ? "Système à surveiller"
            : "Incident en cours"}
      </AlertTitle>
      <AlertDescription>
        {overallMessage(health)} Dernier contrôle : {formatRelative(health.checked_at)}.
      </AlertDescription>
    </Alert>
  );
}

/** Objectif de l'architecture (docs/architecture.md § 1) : API sous 200 ms au 95ᵉ centile. */
const LATENCY_TARGET = { value: 200, label: "Objectif p95 : 200 ms", series: "p95_ms" as const };

const integer = (value: number) => Math.round(value).toLocaleString("fr-FR");
const milliseconds = (value: number) => `${Math.round(value).toLocaleString("fr-FR")} ms`;

function Charts({ health }: { health: SystemHealth }) {
  const daily = health.series.step_seconds >= 3600;
  const stepLabel = daily ? "par heure" : "par tranche de 5 min";
  const points = health.series.points;
  const empty = points.every((point) => point.requests === 0);

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card>
        <CardHeader>
          <CardTitle>Requêtes</CardTitle>
          <CardDescription>Appels reçus par l&apos;API, {stepLabel}.</CardDescription>
        </CardHeader>
        <CardContent>
          {empty ? (
            <p className="py-10 text-center text-sm text-muted-foreground">Aucune requête mesurée sur la période.</p>
          ) : (
            <TimeSeriesChart
              points={points}
              series={[{ key: "requests", label: "Requêtes", format: integer, integer: true }]}
              label="Requêtes reçues"
              daily={daily}
              explanation="Nombre d'appels reçus par l'API dans chaque tranche. Un pic isolé correspond le plus souvent à un import, un export ou un test de charge."
            />
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle>Erreurs serveur</CardTitle>
          <CardDescription>Réponses 5xx, {stepLabel}. Chaque erreur a une référence dans les logs.</CardDescription>
        </CardHeader>
        <CardContent>
          <TimeSeriesChart
            points={points}
            series={[{ key: "errors_5xx", label: "Erreurs 5xx", format: integer, integer: true }]}
            label="Erreurs serveur"
            daily={daily}
            explanation="Réponses en erreur côté serveur (5xx). Chaque erreur porte une référence dans les logs : notez l'heure de la tranche, puis cherchez-la dans le journal de l'API."
          />
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle>Temps de réponse</CardTitle>
          <CardDescription>
            p50 : la moitié des requêtes répond plus vite. p95 : 95 % répondent plus vite, les 5 % les plus lentes
            au-delà. Objectif : p95 sous 200 ms.
          </CardDescription>
        </CardHeader>
        <CardContent>
          {empty ? (
            <p className="py-10 text-center text-sm text-muted-foreground">Pas de mesure de latence sur la période.</p>
          ) : (
            <TimeSeriesChart
              points={points}
              series={[
                { key: "p50_ms", label: "Médiane (p50)", format: milliseconds },
                { key: "p95_ms", label: "p95", format: milliseconds },
              ]}
              label="Temps de réponse"
              daily={daily}
              explanation="p50 : la moitié des requêtes répond plus vite. p95 : 95 % répondent plus vite, seules les 5 % les plus lentes dépassent. Exemple : p95 = 180 ms veut dire que 95 requêtes sur 100 ont répondu en moins de 180 ms. Objectif : p95 sous 200 ms."
              reference={LATENCY_TARGET}
            />
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle>Traitements en attente</CardTitle>
          <CardDescription>Jobs en file (exports, imports, e-mails, alertes), pic {stepLabel}.</CardDescription>
        </CardHeader>
        <CardContent>
          <TimeSeriesChart
            points={points}
            series={[{ key: "queue_depth", label: "En attente", format: integer, integer: true }]}
            label="Traitements en attente"
            daily={daily}
            explanation="Jobs encore en file (exports, imports, e-mails, alertes) au pic de la tranche. Une valeur qui reste haute signifie qu'aucun worker ne les traite : vérifiez que la file de tâches tourne."
          />
        </CardContent>
      </Card>
    </div>
  );
}

function LoadingState() {
  return (
    <div className="grid gap-4" aria-busy aria-label="Chargement de l'état du système">
      <Skeleton className="h-16" />
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {Array.from({ length: 6 }, (_, index) => (
          <Skeleton key={index} className="h-40" />
        ))}
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <Skeleton className="h-64" />
        <Skeleton className="h-64" />
      </div>
    </div>
  );
}

/**
 * Supervision (US-4.3) : santé des composants, métriques HTTP et des files, sauvegardes.
 * Rafraîchie toutes les 30 s ; l'API décide de chaque état (aucune règle inventée ici).
 */
export function SystemHealthPage() {
  const [range, setRange] = useRange();
  const query = useQuery(systemHealthQuery(range));
  const health = query.data;

  return (
    <div className="mx-auto grid max-w-7xl gap-6">
      <PageHeader
        title="Supervision"
        description="État du système, rafraîchi automatiquement toutes les 30 secondes."
        actions={
          <>
            <div role="radiogroup" aria-label="Plage des courbes" className="inline-flex rounded-md border p-0.5">
              {RANGES.map((option) => (
                <button
                  key={option.id}
                  type="button"
                  role="radio"
                  aria-checked={range === option.id}
                  onClick={() => setRange(option.id)}
                  className={cn(
                    "h-8 rounded-sm px-3 text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
                    range === option.id ? "bg-secondary font-medium" : "text-muted-foreground hover:text-foreground",
                  )}
                >
                  {option.label}
                </button>
              ))}
            </div>
            <Button variant="outline" size="sm" onClick={() => void query.refetch()} disabled={query.isFetching}>
              <RefreshCwIcon data-icon="inline-start" className={cn(query.isFetching && "animate-spin")} />
              Actualiser
            </Button>
          </>
        }
      />

      {query.isError && !health ? (
        <Alert variant="destructive">
          <CircleXIcon aria-hidden />
          <AlertTitle>État du système indisponible</AlertTitle>
          <AlertDescription>
            {isApiError(query.error) ? query.error.message : "La supervision ne répond pas."} Réessayez dans un instant.
          </AlertDescription>
        </Alert>
      ) : !health ? (
        <LoadingState />
      ) : (
        <>
          <OverallBanner health={health} />

          <section aria-label="Composants" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {health.checks.map((check) => (
              <CheckCard key={check.key} check={check} />
            ))}
          </section>

          <section aria-label="Métriques" className="grid gap-2">
            <h2 className="flex items-center gap-2 text-lg font-semibold">
              <ActivityIcon className="size-4 text-muted-foreground" aria-hidden />
              Métriques
            </h2>
            <Charts health={health} />
          </section>

          <p className="text-xs text-muted-foreground">
            Version {health.environment.app_version} · PHP {health.environment.php_version} · environnement{" "}
            {health.environment.environment}
          </p>
        </>
      )}
    </div>
  );
}
