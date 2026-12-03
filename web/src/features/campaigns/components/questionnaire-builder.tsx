"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertCircleIcon,
  ArrowLeftIcon,
  CheckIcon,
  CopyPlusIcon,
  RefreshCwIcon,
  SendIcon,
  TriangleAlertIcon,
  Undo2Icon,
} from "lucide-react";
import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { toast } from "sonner";

import { ConfirmDialog } from "@/components/data/confirm-dialog";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { useCustomerLanguages } from "@/components/brand/branding-context";
import { isApiError } from "@/lib/api/errors";

import { questionnaireQuery, useDiscardDraft, useNewDraft, usePublishDraft, useSaveDraft } from "../api";
import {
  type Definition,
  addOption,
  addTemplate,
  dependentsOf,
  duplicateQuestion,
  errorsByQuestion,
  moveQuestion,
  quickAdd,
  relabelQuestion,
  linkToProfile,
  removeQuestion,
  setOptionsFromLines,
  updateQuestion,
} from "../definition";

import { QuestionEditor } from "./question-editor";
import { QuestionnairePreview } from "./questionnaire-preview";
import { QuickAddBar } from "./quick-add-bar";
import { ScriptField } from "./script-field";

type FieldErrors = Record<string, string[]>;

/** Délai d'inactivité avant l'enregistrement automatique. */
const AUTOSAVE_DELAY_MS = 1200;

const timeFormat = new Intl.DateTimeFormat("fr-FR", { hour: "2-digit", minute: "2-digit" });

/**
 * Concepteur de questionnaire (US-3.2), pensé pour aller vite :
 * - ajout express (taper, Entrée) et modèles en un clic ;
 * - une seule question ouverte, les autres résumées en une ligne ;
 * - ENREGISTREMENT AUTOMATIQUE après une courte pause (Ctrl+S pour forcer), sous verrou optimiste.
 *
 * L'édition locale n'est jamais écrasée par la réponse d'un enregistrement lancé par l'écran
 * lui-même : on compare à la dernière version ENVOYÉE (référence), pas au retour normalisé.
 */
export function QuestionnaireBuilder({ id }: { id: string }) {
  // Pas de relecture au retour sur l'onglet : elle écraserait une édition en cours.
  const questionnaire = useQuery({ ...questionnaireQuery(id), refetchOnWindowFocus: false });
  const save = useSaveDraft(id);
  const languages = useCustomerLanguages();
  const publish = usePublishDraft(id);
  const newDraft = useNewDraft(id);
  const discard = useDiscardDraft(id);

  const data = questionnaire.data;
  const draft = data?.draft ?? null;

  const [local, setLocal] = useState<Definition | null>(null);
  /** JSON de la définition connue du serveur pour ce brouillon (référence du « non enregistré »). */
  const [baseline, setBaseline] = useState<string | null>(null);
  /** JSON en cours d'envoi : sa réponse ne doit pas écraser ce que l'utilisateur tape entre-temps. */
  const [sending, setSending] = useState<string | null>(null);
  const [syncedVersion, setSyncedVersion] = useState<string | null>(null);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [conflict, setConflict] = useState(false);
  const [savedAt, setSavedAt] = useState<Date | null>(null);
  const [openIndex, setOpenIndex] = useState<number | null>(0);
  const [focusIndex, setFocusIndex] = useState<number | null>(null);

  // Synchronisation par état dérivé (pas d'effet) quand le serveur renvoie un autre brouillon.
  const serverVersion = draft ? `${draft.id}:${draft.lock_version}` : null;
  if (serverVersion !== syncedVersion) {
    const sameDraft = draft !== null && syncedVersion?.startsWith(`${draft.id}:`) === true;
    setSyncedVersion(serverVersion);

    if (sameDraft && sending !== null) {
      // Notre propre enregistrement : la saisie locale reste la référence de l'utilisateur.
      setBaseline(sending);
      setSending(null);
      setSavedAt(new Date());
    } else {
      setLocal(draft ? draft.definition : null);
      setBaseline(draft ? JSON.stringify(draft.definition) : null);
      setSending(null);
      setErrors({});
      setConflict(false);
    }
  }

  const dirty = local !== null && baseline !== null && JSON.stringify(local) !== baseline;
  const grouped = useMemo(() => errorsByQuestion(errors), [errors]);
  const hasErrors = Object.keys(errors).length > 0;
  const publishedKeys = useMemo(
    () => new Set(data?.published?.definition.questions.map((q) => q.key) ?? []),
    [data?.published],
  );

  const saveDraft = async (manual: boolean): Promise<number | null> => {
    if (!draft || !local) return null;
    const json = JSON.stringify(local);
    setSending(json);
    try {
      const saved = await save.mutateAsync({ definition: local, lockVersion: draft.lock_version });
      if (manual) toast.success("Brouillon enregistré.");
      return saved.draft?.lock_version ?? null;
    } catch (cause) {
      setSending(null);
      if (isApiError(cause) && cause.status === 422) {
        setErrors(cause.fieldErrors);
        if (manual) toast.error("Des points sont à corriger : ils sont signalés sous chaque question.");
      } else if (isApiError(cause) && cause.status === 412) {
        setConflict(true);
      } else {
        toast.error(isApiError(cause) ? (cause.detail ?? cause.message) : "Enregistrement impossible.");
      }
      return null;
    }
  };

  // Enregistrement automatique après une pause de saisie (pas pendant un conflit ou une erreur).
  useEffect(() => {
    if (!dirty || save.isPending || conflict || hasErrors) return;
    const timer = window.setTimeout(() => void saveDraft(false), AUTOSAVE_DELAY_MS);
    return () => window.clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- relancé à chaque changement de saisie
  }, [local, dirty, save.isPending, conflict, hasErrors]);

  // Ctrl+S / ⌘S : enregistrer tout de suite.
  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key?.toLowerCase() === "s" && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        if (dirty && !save.isPending) void saveDraft(true);
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  });

  // Ne jamais perdre une conception en quittant la page avant l'enregistrement.
  useEffect(() => {
    if (!dirty) return;
    const warn = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener("beforeunload", warn);
    return () => window.removeEventListener("beforeunload", warn);
  }, [dirty]);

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
  /** Ajout : la nouvelle question s'ouvre, curseur dans son libellé. */
  const editAndOpen = (next: Definition, index: number) => {
    edit(next);
    setOpenIndex(index);
    setFocusIndex(index);
  };

  const status = save.isPending
    ? { icon: <Spinner className="size-3.5" />, text: "Enregistrement…" }
    : hasErrors
      ? { icon: <TriangleAlertIcon className="size-3.5 text-destructive" />, text: "À corriger avant enregistrement" }
      : dirty
        ? { icon: <span className="size-2 rounded-full bg-warning" />, text: "Modifications en attente" }
        : {
            icon: <CheckIcon className="size-3.5 text-success" />,
            text: savedAt ? `Enregistré à ${timeFormat.format(savedAt)}` : "Enregistré",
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
            {data.published && draft && <span>En service : v{data.published.number}</span>}
            {editable && (
              <span className="flex items-center gap-1.5" role="status" aria-live="polite">
                {status.icon}
                {status.text}
              </span>
            )}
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
              <ConfirmDialog
                trigger={
                  <Button disabled={publish.isPending || save.isPending || hasErrors}>
                    <SendIcon data-icon="inline-start" />
                    Publier la v{draft.number}
                  </Button>
                }
                title={`Publier la version ${draft.number} ?`}
                description="Une version publiée est figée : les campagnes l'utilisent telle quelle et les réponses restent liées à ses questions. Pour la changer ensuite, vous créerez une nouvelle version."
                confirmLabel="Publier"
                onConfirm={async () => {
                  const lockVersion = dirty ? await saveDraft(true) : draft.lock_version;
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
            Vos dernières modifications n&apos;ont pas été enregistrées. Rechargez la version à jour avant de continuer.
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
          <div className="grid gap-3">
            {editable ? (
              <>
                <ScriptField
                  id="questionnaire-intro"
                  label="Accroche lue en début d'appel"
                  description="Les variables (nom du client, de l'agent…) sont remplies automatiquement à l'appel."
                  value={local.intro ?? ""}
                  maxLength={3000}
                  rows={2}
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
                    expanded={openIndex === index}
                    autoFocus={focusIndex === index}
                    onToggle={() => setOpenIndex(openIndex === index ? null : index)}
                    handlers={{
                      onChange: (patch) => edit(updateQuestion(local, index, patch)),
                      onRelabel: (label) => edit(relabelQuestion(local, index, label, publishedKeys)),
                      onMove: (delta) => {
                        edit(moveQuestion(local, index, delta));
                        if (openIndex === index) setOpenIndex(index + delta);
                      },
                      onDuplicate: () => editAndOpen(duplicateQuestion(local, index), index + 1),
                      onAddOption: () => edit(addOption(local, index, "")),
                      onReplaceOptions: (labels) => edit(setOptionsFromLines(local, index, labels)),
                      onLinkProfile: (field) => edit(linkToProfile(local, index, field, languages)),
                      onRemove: () => {
                        const dependents = dependentsOf(local, question.key);
                        edit(removeQuestion(local, index));
                        setOpenIndex(null);
                        if (dependents.length > 0) {
                          toast.info("Les conditions qui dépendaient de cette question ont été retirées.");
                        }
                      },
                    }}
                  />
                ))}

                <QuickAddBar
                  count={local.questions.length}
                  onAdd={(label, kind) => editAndOpen(quickAdd(local, label, kind), local.questions.length)}
                  onTemplate={(templateId) => editAndOpen(addTemplate(local, templateId), local.questions.length)}
                />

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
