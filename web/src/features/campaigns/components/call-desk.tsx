"use client";

import { useQuery } from "@tanstack/react-query";
import {
  LanguagesIcon,
  AlarmClockIcon,
  ArrowLeftIcon,
  CopyIcon,
  ExternalLinkIcon,
  PhoneCallIcon,
  PhoneIcon,
  TicketPlusIcon,
  UserPlusIcon,
  UserRoundCheckIcon,
} from "lucide-react";
import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import { toast } from "sonner";

import { useCustomerLanguages } from "@/components/brand/branding-context";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Field, FieldError, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Kbd } from "@/components/ui/kbd";
import { Label } from "@/components/ui/label";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { Textarea } from "@/components/ui/textarea";
import { meQuery } from "@/features/auth/api";
import { customerQuery } from "@/features/customers/api";
import { CustomerFormDialog } from "@/features/customers/components/customer-form-dialog";
import { languageLabel } from "@/features/customers/languages";
import { useCallPv } from "@/features/pv/actions";
import { TicketForm } from "@/features/tickets/components/ticket-form";
import { isApiError } from "@/lib/api/errors";
import { can } from "@/lib/auth/permissions";
import { readDraft, useDraftWriter } from "@/lib/drafts";
import { useShortcuts } from "@/lib/keyboard/use-shortcuts";
import { pdfErrorMessage } from "@/lib/pdf/pdfmake";
import { cn } from "@/lib/utils";

import {
  type CallOutcome,
  type CallSession,
  callbacksQuery,
  campaignQuery,
  myBaseQuery,
  useFinishCall,
  useNextCall,
  useReleaseCall,
} from "../api";
import {
  OUTCOMES,
  answersForSubmit,
  flattenVariables,
  BETWEEN_CALLS_SECONDS,
  type CallOrigin,
  shouldChain,
  callGuidance,
  suggestOutcome,
  ticketSuggested,
  toOutcomeAnswers,
} from "../call";
import { type IdleReason, idleMessage } from "../bases";
import { type Answers, renderScript, visibleQuestions } from "../definition";

import { CallHistory } from "./call-history";
import { NextCallCountdown } from "./next-call-countdown";
import { CallQuestion } from "./call-question";
import { CustomerDialPicker } from "./customer-dial-picker";
import { DialForm } from "./dial-form";

type Idle =
  | { kind: "ready" }
  | { kind: "empty"; reason: IdleReason; nextDueAt: string | null }
  | { kind: "blocked"; message: string }
  /** Pause courte entre deux appels enchaînés (compte à rebours, annulable). */
  | { kind: "between"; deadline: number };

// Clé renouvelée : l'ancienne (« on » par défaut) ne doit pas réactiver l'enchaînement.
const CHAIN_KEY = "crm:call-desk:auto-next";

/** Enchaînement : désactivé tant que l'agent ne l'a pas choisi, puis mémorisé dans ce navigateur. */
function readChain(): boolean {
  try {
    return window.localStorage.getItem(CHAIN_KEY) === "on";
  } catch {
    return false;
  }
}
type Draft = { answers: Answers; notes: string; outcome: CallOutcome | null };

const timeFormat = new Intl.DateTimeFormat("fr-FR", { hour: "2-digit", minute: "2-digit" });
const dateTimeFormat = new Intl.DateTimeFormat("fr-FR", {
  weekday: "short",
  day: "numeric",
  month: "short",
  hour: "2-digit",
  minute: "2-digit",
});

/** Valeur par défaut d'un rappel : dans une heure, au format du champ datetime-local. */
function inOneHour(): string {
  const date = new Date(Date.now() + 60 * 60_000);
  date.setSeconds(0, 0);
  const offset = date.getTimezoneOffset() * 60_000;
  return new Date(date.getTime() - offset).toISOString().slice(0, 16);
}

function CallTimer({ since }: { since: number }) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(timer);
  }, []);
  const seconds = Math.max(0, Math.floor((now - since) / 1000));

  return (
    <span
      className="font-mono tabular-nums"
      title="Temps passé sur cette fiche"
      aria-label="Temps passé sur cette fiche"
    >
      {String(Math.floor(seconds / 60)).padStart(2, "0")}:{String(seconds % 60).padStart(2, "0")}
    </span>
  );
}

/**
 * Poste d'appel de l'agent (US-3.5) : « Appel suivant », numéro et client reconnu, script avec
 * variables remplies, questions (touches 1 à 9), issue proposée selon les réponses, rappel,
 * ticket créé pendant l'appel, enchaînement automatique. Brouillon local en cas de coupure.
 */
export function CallDesk({ campaignId }: { campaignId: string }) {
  const campaign = useQuery(campaignQuery(campaignId));
  const myBase = useQuery(myBaseQuery(campaignId));
  const callbacks = useQuery(callbacksQuery(campaignId));
  const { data: user } = useQuery(meQuery);
  const next = useNextCall(campaignId);
  const finish = useFinishCall(campaignId);
  const release = useReleaseCall(campaignId);
  const callPv = useCallPv(campaignId);

  const [idle, setIdle] = useState<Idle>({ kind: "ready" });
  const [session, setSession] = useState<CallSession | null>(null);
  /** D'où vient l'appel ouvert : un numéro saisi à la main n'enchaîne jamais. */
  const [origin, setOrigin] = useState<CallOrigin>("list");
  /** Un numéro est en cours de saisie : c'est lui que l'agent veut appeler, pas le suivant de la liste. */
  const [typing, setTyping] = useState(false);
  const [startedAt, setStartedAt] = useState(0);
  const [answers, setAnswers] = useState<Answers>({});
  const [notes, setNotes] = useState("");
  const [outcome, setOutcome] = useState<CallOutcome | null>(null);
  const [callbackAt, setCallbackAt] = useState(inOneHour);
  const [ticketId, setTicketId] = useState<string | null>(null);
  const [customer, setCustomer] = useState<{ id: string; name: string; language: string | null } | null>(null);
  const languages = useCustomerLanguages();
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [chain, setChainState] = useState(readChain);
  const setChain = (value: boolean) => {
    setChainState(value);
    try {
      window.localStorage.setItem(CHAIN_KEY, value ? "on" : "off");
    } catch {
      // Stockage indisponible (navigation privée) : la préférence vaut pour la session.
    }
    if (!value && idle.kind === "between") setIdle({ kind: "ready" });
  };
  const [creatingCustomer, setCreatingCustomer] = useState(false);
  const [creatingTicket, setCreatingTicket] = useState(false);

  const draft = useDraftWriter(session ? `call:${session.contact.id}` : "call:none");
  const fullCustomer = useQuery({ ...customerQuery(customer?.id ?? ""), enabled: creatingTicket && customer !== null });

  const definition = session?.questionnaire?.definition ?? null;
  const variables = session ? flattenVariables(session.variables) : {};
  const visible = definition ? visibleQuestions(definition, answers) : [];
  const suggested = definition ? suggestOutcome(definition, answers) : null;
  const chosenOutcome = outcome ?? suggested;
  const guidance = definition ? callGuidance(definition, answers, outcome) : null;

  /** Amène la question manquante au centre de l'écran et y place le focus (clavier : touches 1 à 9). */
  const goToQuestion = (key: string) => {
    const element = document.getElementById(`call-q-${key}`);
    element?.scrollIntoView({ behavior: "smooth", block: "center" });
    element?.focus({ preventScroll: true });
  };
  const currentQuestion = visible.find((q) => q.options.length > 0 && answers[q.key] === undefined);

  const start = (data: CallSession, from: CallOrigin) => {
    const restored = (() => {
      const raw = readDraft(`call:${data.contact.id}`);
      try {
        return raw ? (JSON.parse(raw) as Draft) : null;
      } catch {
        return null;
      }
    })();
    setSession(data);
    setOrigin(from);
    setStartedAt(Date.now());
    setAnswers(restored?.answers ?? {});
    setNotes(restored?.notes ?? "");
    setOutcome(restored?.outcome ?? null);
    setCallbackAt(inOneHour());
    setTicketId(null);
    setCustomer(
      data.customer
        ? { id: data.customer.id, name: data.customer.name, language: data.customer.preferred_language }
        : null,
    );
    setErrors({});
  };

  // Fin de pause : on appelle le suivant (une seule fois) ; « Rester ici » ou la saisie l'annulent.
  // Référence stable vers la dernière version de askNext (le compte à rebours ne redémarre pas).
  const askNextRef = useRef<() => Promise<void>>(async () => {});
  const elapsed = useCallback(() => void askNextRef.current(), []);
  const stay = useCallback(() => setIdle((current) => (current.kind === "between" ? { kind: "ready" } : current)), []);

  const askNext = async () => {
    try {
      const result = await next.mutateAsync();
      if (result.data) {
        start(result.data, "list");
      } else {
        setSession(null);
        setIdle({
          kind: "empty",
          reason: result.meta?.reason ?? "nothing_due",
          nextDueAt: result.meta?.next_due_at ?? null,
        });
      }
    } catch (cause) {
      setSession(null);
      setIdle({ kind: "blocked", message: isApiError(cause) ? (cause.detail ?? cause.message) : "Appel impossible." });
    }
  };

  useEffect(() => {
    askNextRef.current = askNext;
  });

  const update = (patch: Partial<Draft>) => {
    const value: Draft = { answers, notes, outcome, ...patch };
    if (patch.answers) setAnswers(patch.answers);
    if (patch.notes !== undefined) setNotes(patch.notes);
    if (patch.outcome !== undefined) setOutcome(patch.outcome);
    draft.save(JSON.stringify(value));
  };

  const submit = async () => {
    if (!session || !definition || !chosenOutcome || !guidance?.canFinish) return;
    const callback = chosenOutcome === "callback" ? new Date(callbackAt).toISOString() : null;

    try {
      const recorded = await finish.mutateAsync({
        contactId: session.contact.id,
        body: {
          outcome: chosenOutcome,
          answers: toOutcomeAnswers(answersForSubmit(definition, answers)),
          started_at: new Date(startedAt).toISOString(),
          callback_at: callback,
          notes: notes.trim() || null,
          ticket_id: ticketId,
        },
      });
      draft.discard();
      toast.success(`Appel enregistré : ${OUTCOMES.find((o) => o.value === chosenOutcome)?.label ?? ""}.`, {
        // PV de l'appel à la demande, sans quitter le poste (généré dans le navigateur).
        action: {
          label: "PV (PDF)",
          onClick: () =>
            callPv.mutate(recorded.call.id, {
              onError: (cause) => toast.error(pdfErrorMessage(cause)),
            }),
        },
      });
      setSession(null);
      // Retour à l'accueil du poste ; pause annulable seulement si l'agent a choisi d'enchaîner.
      setIdle(
        shouldChain(chain, origin)
          ? { kind: "between", deadline: Date.now() + BETWEEN_CALLS_SECONDS * 1000 }
          : { kind: "ready" },
      );
    } catch (cause) {
      if (isApiError(cause) && cause.status === 422) {
        const mapped: Record<string, string> = {};
        for (const [field, messages] of Object.entries(cause.fieldErrors)) mapped[field] = messages[0] ?? "";
        setErrors(mapped);
        toast.error("Des réponses sont à compléter ou corriger.");
      } else if (isApiError(cause) && cause.status === 409) {
        toast.error(cause.detail ?? cause.message);
        setSession(null);
        setIdle({ kind: "ready" });
      } else {
        toast.error(isApiError(cause) ? (cause.detail ?? cause.message) : "Enregistrement impossible.");
      }
    }
  };

  // Touches 1 à 9 : répondre à la question en cours ; Entrée (sans appel) : appel suivant.
  const digitHandlers = Object.fromEntries(
    Array.from({ length: 9 }, (_, i) => [
      String(i + 1),
      () => {
        const option = currentQuestion?.options[i];
        if (!currentQuestion || !option) return;
        const value = currentQuestion.type === "multiple_choice" ? [option.key] : option.key;
        update({ answers: { ...answers, [currentQuestion.key]: value } });
      },
    ]),
  );
  useShortcuts(digitHandlers, session !== null);

  // Ctrl+Entrée : terminer l'appel (même pendant une saisie).
  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (
        event.key === "Enter" &&
        (event.ctrlKey || event.metaKey) &&
        session &&
        guidance?.canFinish &&
        !finish.isPending
      ) {
        event.preventDefault();
        void submit();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  });

  const campaignData = campaign.data;

  if (campaign.isError) {
    return (
      <Alert variant="destructive" className="mx-auto max-w-xl">
        <AlertDescription>Cette campagne n&apos;existe pas ou ne vous est pas affectée.</AlertDescription>
      </Alert>
    );
  }

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Button asChild variant="ghost" size="sm" className="-ml-2 w-fit text-muted-foreground">
          <Link href={`/campagnes/${campaignId}`}>
            <ArrowLeftIcon data-icon="inline-start" />
            {campaignData?.name ?? "Campagne"}
          </Link>
        </Button>
        {myBase.data && (
          <p className="text-sm text-muted-foreground tabular-nums" aria-label="Ma base">
            <span className="font-medium text-foreground">Ma base</span> · {myBase.data.to_call} à appeler ·{" "}
            {myBase.data.callbacks} rappel{myBase.data.callbacks > 1 ? "s" : ""} · {myBase.data.done} terminé
            {myBase.data.done > 1 ? "s" : ""}
          </p>
        )}
        <div className="flex items-center gap-2">
          <Checkbox id="chain-calls" checked={chain} onCheckedChange={(value) => setChain(value === true)} />
          <Label htmlFor="chain-calls" className="text-sm font-normal">
            Appel suivant automatique (après {BETWEEN_CALLS_SECONDS} s)
          </Label>
        </div>
      </div>

      {!session ? (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
          <Card className="items-center py-12 text-center">
            <CardContent className="grid justify-items-center gap-4">
              <PhoneCallIcon className="size-10 text-muted-foreground" aria-hidden />
              {idle.kind === "empty" ? (
                <p role="status" className="max-w-sm text-muted-foreground">
                  {idleMessage(idle.reason, idle.nextDueAt, (date) => timeFormat.format(date))}
                </p>
              ) : idle.kind === "blocked" ? (
                <Alert className="max-w-md text-left">
                  <AlertTitle>Appels indisponibles</AlertTitle>
                  <AlertDescription>{idle.message}</AlertDescription>
                </Alert>
              ) : idle.kind === "between" ? null : (
                <p className="text-muted-foreground">Prêt ? Le prochain numéro de votre base vous attend.</p>
              )}
              {idle.kind === "between" ? (
                <NextCallCountdown deadline={idle.deadline} onElapsed={elapsed} onCancel={stay} />
              ) : (
                <Button
                  size="lg"
                  variant={typing ? "outline" : "default"}
                  disabled={next.isPending || typing}
                  onClick={() => void askNext()}
                >
                  {next.isPending ? <Spinner data-icon="inline-start" /> : <PhoneIcon data-icon="inline-start" />}
                  Appel suivant
                </Button>
              )}
              <div className="flex w-full max-w-md items-center gap-3 text-xs text-muted-foreground" aria-hidden>
                <span className="h-px flex-1 bg-border" />
                ou appelez directement, hors de votre base
                <span className="h-px flex-1 bg-border" />
              </div>
              {/* Toujours disponibles : toute action de l'agent arrête le compte à rebours. */}
              <CustomerDialPicker
                campaignId={campaignId}
                onTyping={setTyping}
                onOpened={(data) => start(data, "dial")}
              />
              <DialForm campaignId={campaignId} onTyping={setTyping} onOpened={(data) => start(data, "dial")} />
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2 text-base">
                <AlarmClockIcon className="size-4 text-muted-foreground" aria-hidden />
                Mes rappels
              </CardTitle>
            </CardHeader>
            <CardContent className="text-sm">
              {callbacks.isPending ? (
                <Skeleton className="h-16 w-full" />
              ) : (callbacks.data ?? []).length === 0 ? (
                <p className="text-muted-foreground">Aucun rappel prévu.</p>
              ) : (
                <ul className="grid gap-2">
                  {callbacks.data?.map((contact) => (
                    <li key={contact.id} className="grid">
                      <span className="font-medium">{contact.name ?? contact.phone_display}</span>
                      <span className="text-xs text-muted-foreground">
                        {contact.callback_at ? dateTimeFormat.format(new Date(contact.callback_at)) : ""}
                      </span>
                    </li>
                  ))}
                </ul>
              )}
              <p className="mt-3 text-xs text-muted-foreground">
                Ils vous sont proposés en priorité à l&apos;heure prévue.
              </p>
            </CardContent>
          </Card>
          <div className="lg:col-span-2">
            <CallHistory
              campaignId={campaignId}
              title={can(user, "campaigns.manage") ? "Appels de la campagne" : "Mes appels"}
              description="Les plus récents d'abord. PV de chaque appel en PDF ou Excel, ou tous en un seul fichier."
              showAgent={can(user, "campaigns.manage")}
              exportable={!can(user, "campaigns.manage") || can(user, "campaigns.export")}
            />
          </div>
        </div>
      ) : (
        <div className="grid items-start gap-6 lg:grid-cols-[20rem_minmax(0,1fr)]">
          <aside className="grid gap-4 lg:sticky lg:top-20">
            <Card>
              <CardContent className="grid gap-3">
                <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                  <span>
                    Tentative {session.contact.attempt}/{session.contact.max_attempts}
                  </span>
                  {session.contact.is_callback && <Badge variant="secondary">Rappel</Badge>}
                  <CallTimer since={startedAt} />
                </div>
                <a
                  href={`tel:${session.contact.phone}`}
                  className="text-2xl font-semibold tracking-tight tabular-nums hover:underline"
                >
                  {session.contact.phone_display}
                </a>
                <p className="text-xs text-muted-foreground">
                  Composez ce numéro sur votre téléphone. Le CRM guide l&apos;entretien et l&apos;enregistre.
                </p>
                <div className="flex gap-2">
                  <Button
                    size="sm"
                    className="flex-1"
                    onClick={() =>
                      navigator.clipboard
                        .writeText(session.contact.phone)
                        .then(() => toast.success("Numéro copié."))
                        .catch(() => toast.error("Copie impossible."))
                    }
                  >
                    <CopyIcon data-icon="inline-start" />
                    Copier le numéro
                  </Button>
                  {/* Raccourci pour un poste équipé (softphone, téléphone relié) : ouvre l'application d'appel. */}
                  <Button asChild size="sm" variant="outline" aria-label="Ouvrir dans l'application téléphone">
                    <a href={`tel:${session.contact.phone}`}>
                      <PhoneIcon />
                    </a>
                  </Button>
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                  {customer ? (
                    <UserRoundCheckIcon className="size-4 text-success" aria-hidden />
                  ) : (
                    <UserPlusIcon className="size-4 text-muted-foreground" aria-hidden />
                  )}
                  {customer ? "Client reconnu" : "Client inconnu"}
                </CardTitle>
              </CardHeader>
              <CardContent className="grid gap-3 text-sm">
                {customer ? (
                  <>
                    <Link
                      href={`/clients/${customer.id}`}
                      target="_blank"
                      className="inline-flex items-center gap-1 font-medium hover:underline"
                    >
                      {customer.name}
                      <ExternalLinkIcon className="size-3.5" aria-label="(nouvel onglet)" />
                    </Link>
                    {session.customer?.name_pending && session.customer.id === customer.id && (
                      <p className="text-muted-foreground">Nom à compléter sur la fiche.</p>
                    )}
                    {/* Langue enregistrée lors d'un appel précédent : l'agent salue dans la bonne langue. */}
                    <p className="flex items-center gap-1.5 text-muted-foreground">
                      <LanguagesIcon className="size-3.5" aria-hidden />
                      {customer.language ? (
                        <span>
                          Parle{" "}
                          <span className="font-medium text-foreground">
                            {languageLabel(languages, customer.language)}
                          </span>
                        </span>
                      ) : (
                        <span>Langue préférée non renseignée</span>
                      )}
                    </p>
                    {(session.customer?.tickets ?? []).length > 0 ? (
                      <ul className="grid gap-1.5">
                        {session.customer?.tickets.map((ticket) => (
                          <li key={ticket.id}>
                            <Link href={`/tickets/${ticket.id}`} target="_blank" className="hover:underline">
                              <span className="font-mono text-xs text-muted-foreground">{ticket.reference}</span>{" "}
                              {ticket.subject}
                            </Link>
                            <span className="ml-1 text-xs text-muted-foreground">· {ticket.status.label}</span>
                          </li>
                        ))}
                      </ul>
                    ) : (
                      <p className="text-muted-foreground">Aucune plainte enregistrée.</p>
                    )}
                  </>
                ) : (
                  <>
                    <p className="text-muted-foreground">
                      {session.contact.name
                        ? `Nom fourni par la liste : ${session.contact.name}.`
                        : "Numéro absent du CRM."}
                    </p>
                    <Button variant="outline" size="sm" className="w-fit" onClick={() => setCreatingCustomer(true)}>
                      <UserPlusIcon data-icon="inline-start" />
                      Créer la fiche
                    </Button>
                  </>
                )}
              </CardContent>
            </Card>

            <Field>
              <FieldLabel htmlFor="call-notes">Notes d&apos;appel</FieldLabel>
              <Textarea
                id="call-notes"
                rows={3}
                maxLength={2000}
                value={notes}
                onChange={(event) => update({ notes: event.target.value })}
              />
            </Field>
          </aside>

          <section className="grid gap-4" aria-label="Script et questions">
            {definition?.intro && (
              <p className="rounded-lg bg-muted/60 p-4 leading-relaxed whitespace-pre-line">
                {renderScript(definition.intro, variables)}
              </p>
            )}

            {visible.map((question) => (
              <CallQuestion
                key={question.key}
                question={question}
                position={(definition?.questions.indexOf(question) ?? 0) + 1}
                value={answers[question.key]}
                current={currentQuestion?.key === question.key}
                error={errors[`answers.${question.key}`]}
                variables={variables}
                onChange={(value) => update({ answers: { ...answers, [question.key]: value } })}
              />
            ))}

            {definition && ticketSuggested(definition, answers) && (
              <Alert>
                <TicketPlusIcon />
                <AlertTitle>Le client a une préoccupation</AlertTitle>
                <AlertDescription className="flex flex-wrap items-center gap-3">
                  {ticketId ? "Ticket créé et lié à cet appel." : "Enregistrez-la en ticket pendant l'appel."}
                  {!ticketId && (
                    <Button size="sm" onClick={() => (customer ? setCreatingTicket(true) : setCreatingCustomer(true))}>
                      <TicketPlusIcon data-icon="inline-start" />
                      {customer ? "Créer un ticket" : "Créer la fiche puis le ticket"}
                    </Button>
                  )}
                </AlertDescription>
              </Alert>
            )}

            {definition?.closing && (
              <p className="rounded-lg bg-muted/60 p-4 leading-relaxed whitespace-pre-line">
                {renderScript(definition.closing, variables)}
              </p>
            )}

            <Card className="sticky bottom-4 shadow-lg">
              <CardContent className="grid gap-3">
                <div role="radiogroup" aria-label="Issue de l'appel" className="flex flex-wrap gap-1.5">
                  {OUTCOMES.map((option) => (
                    <button
                      key={option.value}
                      type="button"
                      role="radio"
                      aria-checked={chosenOutcome === option.value}
                      onClick={() => update({ outcome: option.value })}
                      className={cn(
                        "h-8 rounded-md border px-3 text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
                        chosenOutcome === option.value
                          ? "border-primary bg-primary text-primary-foreground"
                          : option.reached
                            ? "bg-card hover:bg-accent"
                            : "bg-card text-muted-foreground hover:bg-accent",
                      )}
                    >
                      {option.label}
                      {suggested === option.value && outcome === null && <span className="sr-only"> (proposé)</span>}
                    </button>
                  ))}
                </div>

                {chosenOutcome === "callback" && (
                  <Field data-invalid={errors.callback_at ? true : undefined} className="max-w-xs">
                    <FieldLabel htmlFor="callback-at">Rappeler le</FieldLabel>
                    <Input
                      id="callback-at"
                      type="datetime-local"
                      value={callbackAt}
                      onChange={(event) => setCallbackAt(event.target.value)}
                    />
                    <FieldError>{errors.callback_at}</FieldError>
                  </Field>
                )}

                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div className="grid gap-1" role="status">
                    <p className={cn("text-xs", guidance?.missing ? "text-foreground" : "text-muted-foreground")}>
                      {guidance?.message}
                    </p>
                    {guidance?.missing && (
                      <button
                        type="button"
                        onClick={() => goToQuestion(guidance.missing!.key)}
                        className="w-fit text-left text-sm font-medium text-primary underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                      >
                        Aller à la question {guidance.missing.position} :{" "}
                        {renderScript(guidance.missing.label, variables)}
                      </button>
                    )}
                  </div>
                  <div className="flex items-center gap-2">
                    <Button
                      variant="ghost"
                      size="sm"
                      disabled={release.isPending}
                      onClick={() =>
                        release.mutate(session.contact.id, {
                          onSuccess: () => {
                            draft.discard();
                            setSession(null);
                            setIdle({ kind: "ready" });
                          },
                          onError: (cause) =>
                            toast.error(isApiError(cause) ? (cause.detail ?? cause.message) : "Action impossible."),
                        })
                      }
                    >
                      Rendre sans appeler
                    </Button>
                    <Button disabled={!guidance?.canFinish || finish.isPending} onClick={() => void submit()}>
                      {finish.isPending && <Spinner data-icon="inline-start" />}
                      Terminer l&apos;appel
                      <Kbd className="ml-1 hidden md:inline-flex">Ctrl ↵</Kbd>
                    </Button>
                  </div>
                </div>
              </CardContent>
            </Card>
          </section>
        </div>
      )}

      {session && (
        <CustomerFormDialog
          open={creatingCustomer}
          onOpenChange={setCreatingCustomer}
          initialPhone={session.contact.phone}
          onSaved={(created) => {
            setCustomer({ id: created.id, name: created.name, language: created.preferred_language });
            setCreatingCustomer(false);
            if (definition && ticketSuggested(definition, answers)) setCreatingTicket(true);
          }}
        />
      )}

      <Dialog open={creatingTicket} onOpenChange={setCreatingTicket}>
        <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>Nouveau ticket pour {customer?.name}</DialogTitle>
            <DialogDescription>Le ticket sera lié à cet appel.</DialogDescription>
          </DialogHeader>
          {fullCustomer.data ? (
            <TicketForm
              customer={fullCustomer.data}
              canRoute={can(user, "tickets.assign")}
              onCreated={(ticket) => {
                setTicketId(ticket.id);
                setCreatingTicket(false);
              }}
            />
          ) : (
            <Skeleton className="h-64 w-full" />
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
