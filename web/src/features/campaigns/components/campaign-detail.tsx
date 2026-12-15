"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertCircleIcon,
  ArrowLeftIcon,
  ClipboardListIcon,
  ClockIcon,
  InfoIcon,
  PencilIcon,
  PhoneOutgoingIcon,
  Trash2Icon,
  UsersIcon,
} from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";

import { ConfirmDialog } from "@/components/data/confirm-dialog";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { meQuery } from "@/features/auth/api";
import { isApiError } from "@/lib/api/errors";
import { can } from "@/lib/auth/permissions";

import { type Campaign, campaignQuery, useCampaignTransition, useDeleteCampaign } from "../api";
import { callNotice, formatRetryDelay } from "../model";

import { AgentBasesCard } from "./agent-bases-card";
import { CallListCard } from "./call-list-card";
import { CampaignResults } from "./campaign-results";
import { CampaignFormDialog } from "./campaign-form-dialog";
import { CampaignStatusBadge } from "./campaign-status-badge";
import { TestFormDialog } from "./test-form-dialog";

const dateFormat = new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "long", year: "numeric" });
const formatDay = (day: string | null) => (day ? dateFormat.format(new Date(`${day}T12:00:00`)) : "—");

/** Actions qui méritent une confirmation (irréversibles ou qui coupent les appels). */
const CONFIRM: Record<string, { title: string; description: string; destructive?: boolean }> = {
  complete: {
    title: "Terminer la campagne ?",
    description: "Plus aucun appel ne sera proposé aux agents. Les réponses recueillies restent consultables.",
    destructive: true,
  },
  archive: {
    title: "Archiver la campagne ?",
    description: "Elle disparaît des listes courantes ; ses résultats sont conservés.",
  },
};

function problemMessage(cause: unknown): string {
  return isApiError(cause) ? (cause.detail ?? cause.message) : "Action impossible.";
}

function Detail({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="grid gap-0.5">
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className="text-sm">{children}</dd>
    </div>
  );
}

function TransitionButtons({ campaign }: { campaign: Campaign }) {
  const transition = useCampaignTransition(campaign.id);
  const run = async (value: string) => {
    try {
      await transition.mutateAsync({ transition: value, version: campaign.version });
      toast.success("Campagne mise à jour.");
    } catch (cause) {
      toast.error(problemMessage(cause));
    }
  };

  return campaign.allowed_transitions.map((action, index) => {
    const confirm = CONFIRM[action.value];
    const button = (
      <Button
        key={action.value}
        variant={index === 0 && !confirm ? "default" : "outline"}
        disabled={transition.isPending}
        onClick={confirm ? undefined : () => void run(action.value)}
      >
        {action.label}
      </Button>
    );

    return confirm ? (
      <ConfirmDialog
        key={action.value}
        trigger={button}
        title={confirm.title}
        description={confirm.description}
        confirmLabel={action.label}
        destructive={confirm.destructive}
        onConfirm={() => run(action.value)}
      />
    ) : (
      button
    );
  });
}

/**
 * Fiche d'une campagne (US-3.3) : réglages, questionnaire figé, équipes, actions permises
 * (renvoyées par l'API selon l'état et les droits).
 */
export function CampaignDetail({ id }: { id: string }) {
  const router = useRouter();
  const campaign = useQuery(campaignQuery(id));
  const { data: user } = useQuery(meQuery);
  const remove = useDeleteCampaign();
  const [editing, setEditing] = useState(false);

  if (campaign.isPending) {
    return (
      <div className="mx-auto grid max-w-5xl gap-4">
        <Skeleton className="h-10 w-80" />
        <Skeleton className="h-48 w-full" />
      </div>
    );
  }

  if (campaign.isError) {
    return (
      <Alert variant="destructive" className="mx-auto max-w-xl">
        <AlertCircleIcon />
        <AlertDescription>
          {isApiError(campaign.error) && campaign.error.status === 404
            ? "Cette campagne n'existe pas ou ne vous est pas affectée."
            : "Impossible de charger la campagne."}
        </AlertDescription>
      </Alert>
    );
  }

  const data = campaign.data;
  const manages = can(user, "campaigns.manage");
  const notice = callNotice(data, manages);

  return (
    <div className="mx-auto grid max-w-5xl gap-6">
      <Button asChild variant="ghost" size="sm" className="-ml-2 w-fit text-muted-foreground">
        <Link href="/campagnes">
          <ArrowLeftIcon data-icon="inline-start" />
          Campagnes
        </Link>
      </Button>

      <header className="flex flex-wrap items-end justify-between gap-4">
        <div className="grid gap-1.5">
          <div className="flex flex-wrap items-center gap-3">
            <h1 className="text-2xl font-semibold tracking-tight">{data.name}</h1>
            <CampaignStatusBadge status={data.status} />
          </div>
          <p className="text-muted-foreground">
            {[data.sponsor, data.period_label].filter(Boolean).join(" · ") || "Sans commanditaire"}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {data.can_edit && (
            <Button variant="outline" onClick={() => setEditing(true)}>
              <PencilIcon data-icon="inline-start" />
              Modifier
            </Button>
          )}
          {data.status.value === "draft" && data.can_edit && (
            <ConfirmDialog
              trigger={
                <Button variant="ghost" className="text-destructive hover:text-destructive">
                  <Trash2Icon data-icon="inline-start" />
                  Supprimer
                </Button>
              }
              title="Supprimer ce brouillon ?"
              description="La campagne n'a jamais été lancée : elle est supprimée définitivement."
              confirmLabel="Supprimer"
              destructive
              onConfirm={async () => {
                await remove.mutateAsync(data.id);
                toast.success("Brouillon supprimé.");
                router.replace("/campagnes");
              }}
            />
          )}
          <TransitionButtons campaign={data} />
          {data.can_call && (
            <Button asChild>
              <Link href={`/campagnes/${data.id}/appels`}>
                <PhoneOutgoingIcon data-icon="inline-start" />
                Passer les appels
              </Link>
            </Button>
          )}
        </div>
      </header>

      {data.description && <p className="max-w-3xl text-sm whitespace-pre-line">{data.description}</p>}

      {notice && (
        <Alert>
          {notice.tone === "warning" ? <ClockIcon /> : <InfoIcon />}
          <AlertTitle>{notice.title}</AlertTitle>
          <AlertDescription>{notice.description}</AlertDescription>
        </Alert>
      )}

      {manages && <CallListCard campaignId={data.id} editable={data.can_edit} />}
      {manages && (
        <AgentBasesCard
          campaignId={data.id}
          editable={["draft", "active", "paused"].includes(data.status.value)}
          active={data.status.value === "active"}
        />
      )}

      <div className="grid gap-4 md:grid-cols-3">
        <Card className="md:col-span-2">
          <CardHeader>
            <CardTitle className="flex items-center gap-2 text-base">
              <PhoneOutgoingIcon className="size-4 text-muted-foreground" aria-hidden />
              Règles d&apos;appel
            </CardTitle>
          </CardHeader>
          <CardContent>
            <dl className="grid gap-4 sm:grid-cols-3">
              <Detail label="Début">{formatDay(data.starts_on)}</Detail>
              <Detail label="Fin">{formatDay(data.ends_on)}</Detail>
              <Detail label="Plage d'appel">
                {data.call_window.start} – {data.call_window.end}
              </Detail>
              <Detail label="Tentatives par contact">{data.max_attempts}</Detail>
              <Detail label="Délai entre tentatives">{formatRetryDelay(data.retry_delay_minutes)}</Detail>
              <Detail label="Lancée le">
                {data.activated_at ? dateFormat.format(new Date(data.activated_at)) : "Pas encore"}
              </Detail>
            </dl>
          </CardContent>
        </Card>

        <div className="grid gap-4">
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2 text-base">
                <ClipboardListIcon className="size-4 text-muted-foreground" aria-hidden />
                Questionnaire
              </CardTitle>
            </CardHeader>
            <CardContent className="grid gap-3 text-sm">
              {data.questionnaire ? (
                data.can_edit ? (
                  <Link
                    href={`/campagnes/questionnaires/${data.questionnaire.id}`}
                    className="font-medium hover:underline"
                  >
                    {data.questionnaire.name} · v{data.questionnaire.number}
                  </Link>
                ) : (
                  <span className="font-medium">
                    {data.questionnaire.name} · v{data.questionnaire.number}
                  </span>
                )
              ) : (
                <span className="text-muted-foreground">À choisir avant le lancement</span>
              )}
              {data.questionnaire && manages && (
                <TestFormDialog
                  questionnaireId={data.questionnaire.id}
                  number={data.questionnaire.number}
                  name={data.questionnaire.name}
                />
              )}
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2 text-base">
                <UsersIcon className="size-4 text-muted-foreground" aria-hidden />
                Équipes
              </CardTitle>
            </CardHeader>
            <CardContent className="text-sm">
              {data.teams.length > 0 ? (
                <ul className="grid gap-1">
                  {data.teams.map((team) => (
                    <li key={team.id}>{team.name}</li>
                  ))}
                </ul>
              ) : (
                <span className="text-muted-foreground">À choisir avant le lancement</span>
              )}
            </CardContent>
          </Card>
        </div>
      </div>

      {manages && <CampaignResults campaignId={data.id} />}

      {data.can_edit && <CampaignFormDialog campaign={data} open={editing} onOpenChange={setEditing} />}
    </div>
  );
}
