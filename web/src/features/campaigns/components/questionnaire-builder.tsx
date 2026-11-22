"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertCircleIcon,
  ArrowLeftIcon,
  CopyPlusIcon,
  PlusIcon,
  RefreshCwIcon,
  SaveIcon,
  SendIcon,
  Undo2Icon,
} from "lucide-react";
import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { toast } from "sonner";

import { ConfirmDialog } from "@/components/data/confirm-dialog";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Kbd } from "@/components/ui/kbd";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { isApiError } from "@/lib/api/errors";

import { questionnaireQuery, useDiscardDraft, useNewDraft, usePublishDraft, useSaveDraft } from "../api";
import {
  type Definition,
  MAX_QUESTIONS,
  QUESTION_KINDS,
  addOption,
  addQuestion,
  dependentsOf,
  errorsByQuestion,
  moveQuestion,
  relabelQuestion,
  removeQuestion,
  updateQuestion,
} from "../definition";

import { QuestionEditor } from "./question-editor";
import { QuestionnairePreview } from "./questionnaire-preview";
import { ScriptField } from "./script-field";

type FieldErrors = Record<string, string[]>;

/**
 * Concepteur de questionnaire (US-3.2). L'édition est locale ; « Enregistrer » envoie le brouillon
 * complet avec sa version de verrou (412 si quelqu'un l'a modifié entre-temps) ; « Publier » fige
 * la version. Sans brouillon, la dernière version publiée s'affiche en lecture seule.
 */
export function QuestionnaireBuilder({ id }: { id: string }) {
  // Pas de relecture au retour sur l'onglet : elle écraserait une édition en cours.
  const questionnaire = useQuery({ ...questionnaireQuery(id), refetchOnWindowFocus: false });
  const save = useSaveDraft(id);
  const publish = usePublishDraft(id);
  const newDraft = useNewDraft(id);
  const discard = useDiscardDraft(id);

  const data = questionnaire.data;
  const draft = data?.draft ?? null;

  const [local, setLocal] = useState<Definition | null>(null);
  const [syncedVersion, setSyncedVersion] = useState<string | null>(null);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [conflict, setConflict] = useState(false);

  // Réinitialisation par état dérivé quand le serveur renvoie un autre brouillon (après
  // enregistrement, publication, nouveau brouillon) — jamais pendant une édition non enregistrée.
  const serverVersion = draft ? `${draft.id}:${draft.lock_version}` : null;
  if (serverVersion !== syncedVersion) {
    setSyncedVersion(serverVersion);
    setLocal(draft ? draft.definition : null);
    setErrors({});
    setConflict(false);
  }

  const dirty = draft !== null && local !== null && JSON.stringify(local) !== JSON.stringify(draft.definition);
  const grouped = useMemo(() => errorsByQuestion(errors), [errors]);
  const publishedKeys = useMemo(
    () => new Set(data?.published?.definition.questions.map((q) => q.key) ?? []),
    [data?.published],
  );

  // Ne jamais perdre une conception en quittant la page.
  useEffect(() => {
    if (!dirty) return;
    const warn = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener("beforeunload", warn);
    return () => window.removeEventListener("beforeunload", warn);
  }, [dirty]);

  const saveDraft = async (): Promise<number | null> => {
    if (!draft || !local) return null;
    try {
      const saved = await save.mutateAsync({ definition: local, lockVersion: draft.lock_version });
      toast.success("Brouillon enregistré.");
      return saved.draft?.lock_version ?? null;
    } catch (cause) {
      if (isApiError(cause) && cause.status === 422) {
        setErrors(cause.fieldErrors as FieldErrors);
        toast.error("Le questionnaire contient des erreurs : elles sont signalées sous chaque question.");
      } else if (isApiError(cause) && cause.status === 412) {
        setConflict(true);
      } else {
        toast.error(isApiError(cause) ? (cause.detail ?? cause.message) : "Enregistrement impossible.");
      }
      return null;
    }
  };

  // Ctrl+S / ⌘S : enregistrer (réflexe des concepteurs, évite le menu « Enregistrer la page »).
  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key?.toLowerCase() === "s" && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        if (dirty && !save.isPending) void saveDraft();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  });

  if (questionnaire.isPending) {
    return (
      <div className="mx-auto grid max-w-6xl gap-4">
        <Skeleton className="h-10 w-72" />
        <Skeleton className="h-64 w-full" />
      </div>
    );
  }

  if (questionnaire.isError || !data) {
    return (
      <Alert variant="destructive" className="mx-auto max-w-xl">
        <AlertCircleIcon />
        <AlertDescription>
          {isApiError(questionnaire.error) && questionnaire.error.status === 404
            ? "Ce questionnaire n'existe pas."
            : "Impossible de charger le questionnaire."}
        </AlertDescription>
      </Alert>
    );
  }

  const definition = local ?? data.published?.definition ?? null;
  const editable = draft !== null && local !== null;
  const edit = (next: Definition) => {
    setLocal(next);
    setErrors({});
  };

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      <Button asChild variant="ghost" size="sm" className="-ml-2 w-fit text-muted-foreground">
        <Link href="/campagnes/questionnaires">
          <ArrowLeftIcon data-icon="inline-start" />
          Questionnaires
        </Link>
      </Button>

      <header className="flex flex-wrap items-end justify-between gap-4">
        <div className="grid gap-1">
          <h1 className="text-2xl font-semibold tracking-tight">{data.name}</h1>
          <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
            {draft ? (
              <Badge variant="outline">Brouillon v{draft.number}</Badge>
            ) : (
              <Badge variant="secondary">Publié · v{data.published?.number}</Badge>
            )}
            {data.published && draft && <span>Version en service : v{data.published.number}</span>}
            {dirty && <span className="font-medium text-foreground">Modifications non enregistrées</span>}
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {editable ? (
            <>
              {data.published && (
                <ConfirmDialog
                  trigger={
                    <Button variant="ghost">
                      <Undo2Icon data-icon="inline-start" />
                      Abandonner le brouillon
                    </Button>
                  }
                  title="Abandonner le brouillon ?"
                  description={`Les modifications de la v${draft.number} sont perdues. La v${data.published.number} reste en service.`}
                  confirmLabel="Abandonner"
                  destructive
                  onConfirm={async () => {
                    await discard.mutateAsync();
                    toast.success("Brouillon abandonné.");
                  }}
                />
              )}
              <Button variant="outline" disabled={!dirty || save.isPending} onClick={() => void saveDraft()}>
                {save.isPending ? <Spinner data-icon="inline-start" /> : <SaveIcon data-icon="inline-start" />}
                Enregistrer
                <Kbd className="ml-1 hidden md:inline-flex">Ctrl S</Kbd>
              </Button>
              <ConfirmDialog
                trigger={
                  <Button disabled={publish.isPending || save.isPending}>
                    <SendIcon data-icon="inline-start" />
                    Publier la v{draft.number}
                  </Button>
                }
                title={`Publier la version ${draft.number} ?`}
                description="Une version publiée est figée : les campagnes l'utilisent telle quelle et les réponses restent liées à ses questions. Pour la changer ensuite, vous créerez une nouvelle version."
                confirmLabel="Publier"
                onConfirm={async () => {
                  const lockVersion = dirty ? await saveDraft() : draft.lock_version;
                  if (lockVersion === null) return;
                  try {
                    await publish.mutateAsync(lockVersion);
                    toast.success(`Version ${draft.number} publiée.`);
                  } catch (cause) {
                    if (isApiError(cause) && cause.status === 412) setConflict(true);
                    else toast.error(isApiError(cause) ? (cause.detail ?? cause.message) : "Publication impossible.");
                  }
                }}
              />
            </>
          ) : (
            <Button
              disabled={newDraft.isPending}
              onClick={() =>
                newDraft.mutate(undefined, {
                  onError: (cause) =>
                    toast.error(isApiError(cause) ? (cause.detail ?? cause.message) : "Action impossible."),
                })
              }
            >
              {newDraft.isPending ? <Spinner data-icon="inline-start" /> : <CopyPlusIcon data-icon="inline-start" />}
              Modifier (nouvelle version)
            </Button>
          )}
        </div>
      </header>

      {conflict && (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertTitle>Quelqu&apos;un a modifié ce brouillon entre-temps</AlertTitle>
          <AlertDescription className="flex flex-wrap items-center gap-3">
            Vos modifications n&apos;ont pas été enregistrées. Rechargez la version à jour avant de recommencer.
            <Button size="sm" variant="outline" onClick={() => void questionnaire.refetch()}>
              <RefreshCwIcon data-icon="inline-start" />
              Recharger
            </Button>
          </AlertDescription>
        </Alert>
      )}

      {grouped.general.length > 0 && (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{grouped.general.join(" ")}</AlertDescription>
        </Alert>
      )}

      {definition && (
        <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
          <div className="grid gap-4">
            {editable ? (
              <>
                <ScriptField
                  id="questionnaire-intro"
                  label="Accroche lue en début d'appel"
                  description="Remplace les « Mr/Mme XX » et « XXX » : les variables sont remplies automatiquement."
                  value={local.intro ?? ""}
                  maxLength={3000}
                  error={errors["definition.intro"]?.[0]}
                  onChange={(intro) => edit({ ...local, intro: intro || null })}
                />

                {local.questions.map((question, index) => (
                  <QuestionEditor
                    key={`${index}-${question.key}`}
                    definition={local}
                    index={index}
                    errors={grouped.questions[index] ?? []}
                    publishedKeys={publishedKeys}
                    handlers={{
                      onChange: (patch) => edit(updateQuestion(local, index, patch)),
                      onRelabel: (label) => edit(relabelQuestion(local, index, label, publishedKeys)),
                      onMove: (delta) => edit(moveQuestion(local, index, delta)),
                      onAddOption: () => edit(addOption(local, index, `Choix ${question.options.length + 1}`)),
                      onRemove: () => {
                        const dependents = dependentsOf(local, question.key);
                        edit(removeQuestion(local, index));
                        if (dependents.length > 0) {
                          toast.info("Les conditions qui dépendaient de cette question ont été retirées.");
                        }
                      },
                    }}
                  />
                ))}

                <DropdownMenu>
                  <DropdownMenuTrigger asChild>
                    <Button variant="outline" className="w-fit" disabled={local.questions.length >= MAX_QUESTIONS}>
                      <PlusIcon data-icon="inline-start" />
                      Ajouter une question
                    </Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="start" className="w-64">
                    {QUESTION_KINDS.map((kind) => (
                      <DropdownMenuItem key={kind.value} onSelect={() => edit(addQuestion(local, kind.value))}>
                        <span className="grid">
                          <span>{kind.label}</span>
                          <span className="text-xs text-muted-foreground">{kind.hint}</span>
                        </span>
                      </DropdownMenuItem>
                    ))}
                  </DropdownMenuContent>
                </DropdownMenu>

                <ScriptField
                  id="questionnaire-closing"
                  label="Conclusion lue en fin d'appel"
                  value={local.closing ?? ""}
                  maxLength={1000}
                  rows={2}
                  error={errors["definition.closing"]?.[0]}
                  onChange={(closing) => edit({ ...local, closing: closing || null })}
                />
              </>
            ) : (
              <Alert>
                <AlertCircleIcon />
                <AlertDescription>
                  Version publiée, en lecture seule. « Modifier » crée une nouvelle version copiée de celle-ci ; les
                  campagnes en cours gardent la leur.
                </AlertDescription>
              </Alert>
            )}
          </div>

          <div className="lg:sticky lg:top-20">
            <QuestionnairePreview definition={definition} />
          </div>
        </div>
      )}
    </div>
  );
}
