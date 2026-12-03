"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, ChartPieIcon, ClipboardListIcon, MegaphoneIcon, PlusIcon } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { z } from "zod";

import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Skeleton } from "@/components/ui/skeleton";
import { meQuery } from "@/features/auth/api";
import { can } from "@/lib/auth/permissions";
import { cn } from "@/lib/utils";

import { type CampaignStatus, campaignsQuery } from "../api";

import { CampaignFormDialog } from "./campaign-form-dialog";
import { CampaignStatusBadge } from "./campaign-status-badge";

const FILTERS: { value: CampaignStatus | null; label: string }[] = [
  { value: null, label: "Toutes" },
  { value: "active", label: "Actives" },
  { value: "paused", label: "En pause" },
  { value: "draft", label: "Brouillons" },
  { value: "completed", label: "Terminées" },
  { value: "archived", label: "Archivées" },
];

/** Filtre de statut porté par l'URL, validé (valeur inconnue → toutes). */
const statusParam = z.enum(["draft", "active", "paused", "completed", "archived"]).nullable().catch(null);

const dateFormat = new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "short", year: "numeric" });
const formatDay = (day: string) => dateFormat.format(new Date(`${day}T12:00:00`));

/**
 * Campagnes d'appels (US-3.3) : pilotage pour superviseurs, qualité et administrateurs ;
 * pour un agent, uniquement les campagnes lancées de son équipe.
 */
export function CampaignsPage() {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const { data: user } = useQuery(meQuery);
  const manages = can(user, "campaigns.manage");
  const status = statusParam.parse(searchParams.get("statut"));
  const campaigns = useQuery(campaignsQuery(status));
  const [creating, setCreating] = useState(false);
  const list = campaigns.data ?? [];

  return (
    <div className="mx-auto grid max-w-5xl gap-6">
      <PageHeader
        title="Campagnes d'appels"
        description={
          manages ? "Appels sortants : questionnaire, équipes et règles de relance." : "Les campagnes de votre équipe."
        }
        actions={
          <>
            <Button asChild variant="outline">
              <Link href="/campagnes/statistiques">
                <ChartPieIcon data-icon="inline-start" />
                Statistiques
              </Link>
            </Button>
            {manages && (
              <>
                <Button asChild variant="outline">
                  <Link href="/campagnes/questionnaires">
                    <ClipboardListIcon data-icon="inline-start" />
                    Questionnaires
                  </Link>
                </Button>
                <Button onClick={() => setCreating(true)}>
                  <PlusIcon data-icon="inline-start" />
                  Nouvelle campagne
                </Button>
              </>
            )}
          </>
        }
      />

      {manages && (
        <nav aria-label="Filtrer par statut" className="flex flex-wrap gap-1 border-b">
          {FILTERS.map((filter) => (
            <button
              key={filter.label}
              type="button"
              aria-current={status === filter.value ? "page" : undefined}
              onClick={() =>
                router.replace(filter.value ? `${pathname}?statut=${filter.value}` : pathname, { scroll: false })
              }
              className={cn(
                "-mb-px border-b-2 px-3 py-2 text-sm font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
                status === filter.value
                  ? "border-primary text-foreground"
                  : "border-transparent text-muted-foreground hover:text-foreground",
              )}
            >
              {filter.label}
            </button>
          ))}
        </nav>
      )}

      {campaigns.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>Impossible de charger les campagnes.</AlertDescription>
        </Alert>
      ) : campaigns.isPending ? (
        <div className="grid gap-2">
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className="h-20 w-full rounded-lg" />
          ))}
        </div>
      ) : list.length === 0 ? (
        <Empty className="border bg-card">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <MegaphoneIcon />
            </EmptyMedia>
            <EmptyTitle>Aucune campagne</EmptyTitle>
            <EmptyDescription>
              {manages
                ? "Créez une campagne à partir d'un questionnaire publié."
                : "Aucune campagne n'est en cours pour votre équipe."}
            </EmptyDescription>
          </EmptyHeader>
          {manages && (
            <EmptyContent>
              <Button onClick={() => setCreating(true)}>
                <PlusIcon data-icon="inline-start" />
                Nouvelle campagne
              </Button>
            </EmptyContent>
          )}
        </Empty>
      ) : (
        <ul className="grid gap-2">
          {list.map((campaign) => (
            <li key={campaign.id} className="group relative rounded-lg border bg-card px-4 py-3 hover:bg-accent/40">
              <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <Link
                  href={`/campagnes/${campaign.id}`}
                  className="min-w-0 flex-1 truncate font-medium outline-none group-hover:underline after:absolute after:inset-0 focus-visible:after:rounded-lg focus-visible:after:ring-2 focus-visible:after:ring-ring"
                >
                  {campaign.name}
                </Link>
                <CampaignStatusBadge status={campaign.status} />
              </div>
              <p className="mt-1 flex flex-wrap gap-x-3 text-sm text-muted-foreground">
                {campaign.sponsor && <span>{campaign.sponsor}</span>}
                {campaign.period_label && <span>{campaign.period_label}</span>}
                {campaign.starts_on && (
                  <span>
                    {formatDay(campaign.starts_on)}
                    {campaign.ends_on && ` → ${formatDay(campaign.ends_on)}`}
                  </span>
                )}
                <span>{campaign.teams.map((team) => team.name).join(", ") || "Aucune équipe"}</span>
              </p>
            </li>
          ))}
        </ul>
      )}

      {manages && <CampaignFormDialog open={creating} onOpenChange={setCreating} />}
    </div>
  );
}
