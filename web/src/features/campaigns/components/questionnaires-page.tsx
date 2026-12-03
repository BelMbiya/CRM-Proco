"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, ArchiveIcon, ClipboardListIcon, PencilLineIcon, PlusIcon } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Field, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { Textarea } from "@/components/ui/textarea";
import { isApiError } from "@/lib/api/errors";
import { formatRelative } from "@/lib/format/date";

import { type QuestionnaireSummary, questionnairesQuery, useCreateQuestionnaire } from "../api";

function CreateDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
  const router = useRouter();
  const create = useCreateQuestionnaire();
  const [name, setName] = useState("");
  const [description, setDescription] = useState("");
  const [error, setError] = useState<string | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    try {
      const created = await create.mutateAsync({ name: name.trim(), description: description.trim() || null });
      onOpenChange(false);
      router.push(`/campagnes/questionnaires/${created.id}`);
    } catch (cause) {
      setError(isApiError(cause) ? (cause.firstFieldError("name") ?? cause.message) : "Création impossible.");
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Nouveau questionnaire</DialogTitle>
          <DialogDescription>
            Un brouillon est préparé avec la question de consentement (Oui / Non / Me rappeler).
          </DialogDescription>
        </DialogHeader>
        <form id="create-questionnaire" onSubmit={submit} noValidate>
          <FieldGroup>
            <Field data-invalid={error ? true : undefined}>
              <FieldLabel htmlFor="questionnaire-name">Nom</FieldLabel>
              <Input
                id="questionnaire-name"
                maxLength={120}
                autoComplete="off"
                placeholder="Ex. RNPS Détracteurs"
                value={name}
                aria-invalid={error ? true : undefined}
                onChange={(event) => {
                  setName(event.target.value);
                  setError(null);
                }}
              />
              <FieldError>{error}</FieldError>
            </Field>
            <Field>
              <FieldLabel htmlFor="questionnaire-description">Description (facultatif)</FieldLabel>
              <Textarea
                id="questionnaire-description"
                rows={2}
                maxLength={2000}
                value={description}
                onChange={(event) => setDescription(event.target.value)}
              />
            </Field>
          </FieldGroup>
        </form>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Annuler
          </Button>
          <Button type="submit" form="create-questionnaire" disabled={create.isPending || name.trim().length < 3}>
            {create.isPending && <Spinner data-icon="inline-start" />}
            Créer et concevoir
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function VersionState({ questionnaire }: { questionnaire: QuestionnaireSummary }) {
  return (
    <div className="flex flex-wrap items-center gap-1.5">
      {questionnaire.published ? (
        <Badge variant="secondary">Publié · v{questionnaire.published.number}</Badge>
      ) : (
        <Badge variant="outline">Jamais publié</Badge>
      )}
      {questionnaire.draft && (
        <Badge variant="outline" className="gap-1">
          <PencilLineIcon className="size-3" aria-hidden />
          Brouillon v{questionnaire.draft.number}
        </Badge>
      )}
      {questionnaire.archived && (
        <Badge variant="outline" className="gap-1 text-muted-foreground">
          <ArchiveIcon className="size-3" aria-hidden />
          Archivé
        </Badge>
      )}
    </div>
  );
}

/**
 * Questionnaires d'appel (US-3.2) : liste et création. Conception réservée à campaigns.manage.
 */
export function QuestionnairesPage() {
  const questionnaires = useQuery(questionnairesQuery);
  const [creating, setCreating] = useState(false);
  const list = questionnaires.data ?? [];

  return (
    <div className="mx-auto grid max-w-4xl gap-6">
      <PageHeader
        title="Questionnaires"
        description="Scripts et questions déroulés par les agents pendant les appels. Une version publiée est figée."
        actions={
          <Button onClick={() => setCreating(true)}>
            <PlusIcon data-icon="inline-start" />
            Nouveau questionnaire
          </Button>
        }
      />

      {questionnaires.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>Impossible de charger les questionnaires.</AlertDescription>
        </Alert>
      ) : questionnaires.isPending ? (
        <div className="grid gap-2">
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className="h-16 w-full rounded-lg" />
          ))}
        </div>
      ) : list.length === 0 ? (
        <Empty className="border bg-card">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <ClipboardListIcon />
            </EmptyMedia>
            <EmptyTitle>Aucun questionnaire</EmptyTitle>
            <EmptyDescription>Créez le script de votre première campagne d&apos;appels.</EmptyDescription>
          </EmptyHeader>
          <EmptyContent>
            <Button onClick={() => setCreating(true)}>
              <PlusIcon data-icon="inline-start" />
              Nouveau questionnaire
            </Button>
          </EmptyContent>
        </Empty>
      ) : (
        <ul className="divide-y rounded-lg border bg-card">
          {list.map((questionnaire) => (
            <li key={questionnaire.id} className="group relative flex items-center gap-4 px-4 py-3">
              <div className="grid min-w-0 flex-1 gap-1">
                <Link
                  href={`/campagnes/questionnaires/${questionnaire.id}`}
                  className="truncate font-medium outline-none group-hover:underline after:absolute after:inset-0 focus-visible:after:rounded-lg focus-visible:after:ring-2 focus-visible:after:ring-ring"
                >
                  {questionnaire.name}
                </Link>
                {questionnaire.description && (
                  <p className="truncate text-sm text-muted-foreground">{questionnaire.description}</p>
                )}
              </div>
              <VersionState questionnaire={questionnaire} />
              <span className="hidden w-28 text-right text-xs text-muted-foreground sm:block">
                {formatRelative(questionnaire.updated_at)}
              </span>
            </li>
          ))}
        </ul>
      )}

      <CreateDialog open={creating} onOpenChange={setCreating} />
    </div>
  );
}
