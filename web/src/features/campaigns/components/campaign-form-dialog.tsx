"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { Controller, useForm } from "react-hook-form";
import { toast } from "sonner";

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
import {
  Field,
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
  FieldLegend,
  FieldSet,
} from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { Textarea } from "@/components/ui/textarea";
import { teamsQuery } from "@/features/tickets/api";
import { isApiError } from "@/lib/api/errors";

import { type Campaign, questionnairesQuery, useCreateCampaign, useUpdateCampaign } from "../api";
import {
  type CampaignFormValues,
  EMPTY_CAMPAIGN,
  RETRY_PRESETS,
  campaignFormSchema,
  formatRetryDelay,
  toCampaignBody,
} from "../model";

const NONE = "none";

function valuesFrom(campaign: Campaign): CampaignFormValues {
  return {
    name: campaign.name,
    sponsor: campaign.sponsor ?? "",
    period_label: campaign.period_label ?? "",
    description: campaign.description ?? "",
    starts_on: campaign.starts_on ?? "",
    ends_on: campaign.ends_on ?? "",
    questionnaire_version_id: campaign.questionnaire?.version_id ?? "",
    team_ids: campaign.teams.map((team) => team.id),
    max_attempts: campaign.max_attempts,
    retry_delay_minutes: campaign.retry_delay_minutes,
    call_start: campaign.call_window.start,
    call_end: campaign.call_window.end,
  };
}

/** Champs de l'API → champs du formulaire (pour placer les erreurs 422 sous le bon champ). */
const API_FIELDS: Record<string, keyof CampaignFormValues> = {
  name: "name",
  sponsor: "sponsor",
  period_label: "period_label",
  description: "description",
  starts_on: "starts_on",
  ends_on: "ends_on",
  questionnaire_version_id: "questionnaire_version_id",
  team_ids: "team_ids",
  max_attempts: "max_attempts",
  retry_delay_minutes: "retry_delay_minutes",
  "call_window.start": "call_start",
  "call_window.end": "call_end",
};

/**
 * Création ou modification d'une campagne (US-3.3). Le questionnaire n'est proposé qu'en version
 * publiée, et seulement tant que la campagne n'a pas été lancée (règle renvoyée par l'API).
 */
export function CampaignFormDialog({
  campaign,
  open,
  onOpenChange,
}: {
  campaign?: Campaign;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const router = useRouter();
  const create = useCreateCampaign();
  const update = useUpdateCampaign(campaign?.id ?? "");
  const questionnaires = useQuery({ ...questionnairesQuery, enabled: open });
  const teams = useQuery({ ...teamsQuery, enabled: open });
  const [lastOpen, setLastOpen] = useState(open);

  const form = useForm<CampaignFormValues>({
    resolver: zodResolver(campaignFormSchema),
    defaultValues: campaign ? valuesFrom(campaign) : EMPTY_CAMPAIGN,
  });

  // Réouverture : repartir de l'état serveur (état dérivé, sans effet).
  if (open !== lastOpen) {
    setLastOpen(open);
    if (open) form.reset(campaign ? valuesFrom(campaign) : EMPTY_CAMPAIGN);
  }

  const canChangeQuestionnaire = campaign ? campaign.can_change_questionnaire : true;
  const published = (questionnaires.data ?? []).filter((q) => q.published && !q.archived);

  const onSubmit = form.handleSubmit(async (values) => {
    const body = toCampaignBody(values);
    try {
      if (campaign) {
        const { questionnaire_version_id, ...rest } = body;
        await update.mutateAsync({
          ...rest,
          ...(canChangeQuestionnaire && { questionnaire_version_id }),
          version: campaign.version,
        });
        toast.success("Campagne mise à jour.");
        onOpenChange(false);
      } else {
        const created = await create.mutateAsync(body);
        toast.success("Campagne créée en brouillon.");
        onOpenChange(false);
        router.push(`/campagnes/${created.id}`);
      }
    } catch (cause) {
      if (!isApiError(cause)) {
        toast.error("Une erreur inattendue est survenue.");
        return;
      }
      if (cause.status === 412) {
        toast.error("La campagne a été modifiée entre-temps : rouvrez-la pour repartir de la version à jour.");
        return;
      }
      let mapped = false;
      for (const [apiField, field] of Object.entries(API_FIELDS)) {
        const message = cause.firstFieldError(apiField);
        if (message) {
          form.setError(field, { message }, { shouldFocus: !mapped });
          mapped = true;
        }
      }
      if (!mapped) toast.error(cause.detail ?? cause.message);
    }
  });

  const { errors, isSubmitting } = form.formState;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{campaign ? `Modifier « ${campaign.name} »` : "Nouvelle campagne"}</DialogTitle>
          <DialogDescription>
            Une campagne se crée en brouillon ; elle se lance quand un questionnaire publié et au moins une équipe sont
            choisis.
          </DialogDescription>
        </DialogHeader>

        <form id="campaign-form" onSubmit={onSubmit} noValidate className="grid gap-6">
          <FieldGroup>
            <Field data-invalid={errors.name ? true : undefined}>
              <FieldLabel htmlFor="campaign-name">Nom</FieldLabel>
              <Input id="campaign-name" maxLength={150} autoComplete="off" {...form.register("name")} />
              <FieldError errors={[errors.name]} />
            </Field>

            <div className="grid gap-4 sm:grid-cols-2">
              <Field data-invalid={errors.sponsor ? true : undefined}>
                <FieldLabel htmlFor="campaign-sponsor">Commanditaire</FieldLabel>
                <Input
                  id="campaign-sponsor"
                  maxLength={120}
                  placeholder="Ex. Vodacom Congo"
                  {...form.register("sponsor")}
                />
                <FieldError errors={[errors.sponsor]} />
              </Field>
              <Field data-invalid={errors.period_label ? true : undefined}>
                <FieldLabel htmlFor="campaign-period">Période ciblée</FieldLabel>
                <Input
                  id="campaign-period"
                  maxLength={60}
                  placeholder="Ex. Mars 2026"
                  {...form.register("period_label")}
                />
                <FieldDescription>Disponible dans le script : {"{campagne.periode}"}</FieldDescription>
              </Field>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
              <Field data-invalid={errors.starts_on ? true : undefined}>
                <FieldLabel htmlFor="campaign-start">Début</FieldLabel>
                <Input id="campaign-start" type="date" {...form.register("starts_on")} />
              </Field>
              <Field data-invalid={errors.ends_on ? true : undefined}>
                <FieldLabel htmlFor="campaign-end">Fin</FieldLabel>
                <Input id="campaign-end" type="date" {...form.register("ends_on")} />
                <FieldError errors={[errors.ends_on]} />
              </Field>
            </div>

            <Field data-invalid={errors.questionnaire_version_id ? true : undefined}>
              <FieldLabel htmlFor="campaign-questionnaire">Questionnaire</FieldLabel>
              <Controller
                control={form.control}
                name="questionnaire_version_id"
                render={({ field }) => (
                  <Select
                    value={field.value || NONE}
                    onValueChange={(value) => field.onChange(value === NONE ? "" : value)}
                    disabled={!canChangeQuestionnaire}
                  >
                    <SelectTrigger id="campaign-questionnaire" className="w-full">
                      <SelectValue placeholder={questionnaires.isPending ? "Chargement…" : "Choisir"} />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value={NONE}>À choisir plus tard</SelectItem>
                      {campaign?.questionnaire &&
                        !published.some((q) => q.published?.id === campaign.questionnaire?.version_id) && (
                          <SelectItem value={campaign.questionnaire.version_id}>
                            {campaign.questionnaire.name} · v{campaign.questionnaire.number}
                          </SelectItem>
                        )}
                      {published.map((questionnaire) => (
                        <SelectItem key={questionnaire.id} value={questionnaire.published?.id ?? ""}>
                          {questionnaire.name} · v{questionnaire.published?.number}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
              <FieldDescription>
                {canChangeQuestionnaire
                  ? "Seules les versions publiées sont proposées. La version choisie reste figée pour toute la campagne."
                  : "Figé : la campagne a été lancée, les réponses sont liées à cette version."}
              </FieldDescription>
              <FieldError errors={[errors.questionnaire_version_id]} />
            </Field>

            <FieldSet data-invalid={errors.team_ids ? true : undefined}>
              <FieldLegend variant="label">Équipes qui passent les appels</FieldLegend>
              <Controller
                control={form.control}
                name="team_ids"
                render={({ field }) => (
                  <div className="grid gap-2 sm:grid-cols-2">
                    {(teams.data ?? []).map((team) => {
                      const id = `campaign-team-${team.id}`;
                      const checked = field.value.includes(team.id);

                      return (
                        <div key={team.id} className="flex items-center gap-2">
                          <Checkbox
                            id={id}
                            checked={checked}
                            onCheckedChange={(value) =>
                              field.onChange(
                                value === true ? [...field.value, team.id] : field.value.filter((t) => t !== team.id),
                              )
                            }
                          />
                          <Label htmlFor={id} className="font-normal">
                            {team.name}
                          </Label>
                        </div>
                      );
                    })}
                  </div>
                )}
              />
              <FieldError errors={[errors.team_ids]} />
            </FieldSet>

            <div className="grid gap-4 sm:grid-cols-4">
              <Field data-invalid={errors.max_attempts ? true : undefined}>
                <FieldLabel htmlFor="campaign-attempts">Tentatives</FieldLabel>
                <Input
                  id="campaign-attempts"
                  type="number"
                  min={1}
                  max={10}
                  {...form.register("max_attempts", { valueAsNumber: true })}
                />
                <FieldError errors={[errors.max_attempts]} />
              </Field>
              <Field>
                <FieldLabel htmlFor="campaign-delay">Délai entre tentatives</FieldLabel>
                <Controller
                  control={form.control}
                  name="retry_delay_minutes"
                  render={({ field }) => (
                    <Select value={String(field.value)} onValueChange={(value) => field.onChange(Number(value))}>
                      <SelectTrigger id="campaign-delay" className="w-full">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {[...new Set([...RETRY_PRESETS, field.value])]
                          .sort((a, b) => a - b)
                          .map((minutes) => (
                            <SelectItem key={minutes} value={String(minutes)}>
                              {formatRetryDelay(minutes)}
                            </SelectItem>
                          ))}
                      </SelectContent>
                    </Select>
                  )}
                />
              </Field>
              <Field data-invalid={errors.call_start ? true : undefined}>
                <FieldLabel htmlFor="campaign-call-start">Appels dès</FieldLabel>
                <Input id="campaign-call-start" type="time" {...form.register("call_start")} />
              </Field>
              <Field data-invalid={errors.call_end ? true : undefined}>
                <FieldLabel htmlFor="campaign-call-end">Jusqu&apos;à</FieldLabel>
                <Input id="campaign-call-end" type="time" {...form.register("call_end")} />
                <FieldError errors={[errors.call_end]} />
              </Field>
            </div>

            <Field>
              <FieldLabel htmlFor="campaign-description">Description (facultatif)</FieldLabel>
              <Textarea id="campaign-description" rows={2} maxLength={2000} {...form.register("description")} />
            </Field>
          </FieldGroup>
        </form>

        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Annuler
          </Button>
          <Button type="submit" form="campaign-form" disabled={isSubmitting}>
            {isSubmitting && <Spinner data-icon="inline-start" />}
            {campaign ? "Enregistrer" : "Créer le brouillon"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
