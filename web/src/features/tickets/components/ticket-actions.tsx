"use client";

import { useQuery } from "@tanstack/react-query";
import {
  BanIcon,
  CheckCheckIcon,
  CircleCheckIcon,
  HandIcon,
  PauseIcon,
  PlayIcon,
  RotateCcwIcon,
  UserCogIcon,
  type LucideIcon,
} from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { Textarea } from "@/components/ui/textarea";
import { isApiError } from "@/lib/api/errors";

import { teamsQuery, useAssignTicket, useClaimTicket, useTransitionTicket } from "../api";
import { ticketActionError } from "../errors";
import {
  type AllowedTransition,
  DESTRUCTIVE_TRANSITIONS,
  type TicketDetail,
  type TransitionValue,
  reasonLabel,
} from "../model";

const ICONS: Record<TransitionValue, LucideIcon> = {
  start: PlayIcon,
  wait_for_customer: PauseIcon,
  wait_for_third_party: PauseIcon,
  resume: PlayIcon,
  resolve: CircleCheckIcon,
  reopen: RotateCcwIcon,
  close: CheckCheckIcon,
  cancel: BanIcon,
};

/** Action principale mise en avant ; les autres restent secondaires. */
const PRIMARY: readonly TransitionValue[] = ["start", "resume", "resolve", "close"];

/**
 * Dialogue de transition : motif (ou note de résolution) quand le domaine l'exige,
 * confirmation explicite pour les transitions terminales.
 */
function TransitionDialog({
  ticket,
  transition,
  onClose,
}: {
  ticket: TicketDetail;
  transition: AllowedTransition | null;
  onClose: () => void;
}) {
  const mutation = useTransitionTicket(ticket.id);
  const [reason, setReason] = useState("");
  const [error, setError] = useState<string | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!transition) return;

    const trimmed = reason.trim();
    if (transition.requires_reason && trimmed.length < 3) {
      setError(`${reasonLabel(transition.value)} obligatoire (3 caractères minimum).`);
      return;
    }

    try {
      await mutation.mutateAsync({ transition: transition.value, version: ticket.version, reason: trimmed || null });
      toast.success(`${transition.label} : fait.`);
      setReason("");
      setError(null);
      onClose();
    } catch (cause) {
      if (isApiError(cause) && cause.firstFieldError("reason")) {
        setError(cause.firstFieldError("reason") ?? null);
        return;
      }
      toast.error(ticketActionError(cause));
      onClose();
    }
  };

  const destructive = transition ? DESTRUCTIVE_TRANSITIONS.includes(transition.value) : false;

  return (
    <Dialog
      open={transition !== null}
      onOpenChange={(open) => {
        if (!open) {
          setReason("");
          setError(null);
          onClose();
        }
      }}
    >
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{transition?.label}</DialogTitle>
          <DialogDescription>
            {transition?.value === "close"
              ? "Le ticket sera définitivement clos. Un nouveau problème fera l'objet d'un nouveau ticket."
              : transition?.value === "cancel"
                ? "Le ticket sera annulé définitivement (doublon, erreur de saisie…)."
                : `Ticket ${ticket.reference} — ${ticket.subject}`}
          </DialogDescription>
        </DialogHeader>

        <form id="ticket-transition" onSubmit={submit} noValidate>
          <FieldGroup>
            <Field data-invalid={error ? true : undefined}>
              <FieldLabel htmlFor="transition-reason">
                {transition ? reasonLabel(transition.value) : "Motif"}
                {!transition?.requires_reason && (
                  <span className="font-normal text-muted-foreground"> (facultatif)</span>
                )}
              </FieldLabel>
              <Textarea
                id="transition-reason"
                rows={4}
                maxLength={2000}
                value={reason}
                aria-invalid={error ? true : undefined}
                onChange={(event) => {
                  setReason(event.target.value);
                  if (error) setError(null);
                }}
              />
              {transition?.value === "resolve" && (
                <FieldDescription>Ce qui a été fait pour le client : visible dans la chronologie.</FieldDescription>
              )}
              <FieldError>{error}</FieldError>
            </Field>
          </FieldGroup>
        </form>

        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            Retour
          </Button>
          <Button
            type="submit"
            form="ticket-transition"
            variant={destructive ? "destructive" : "default"}
            disabled={mutation.isPending}
          >
            {mutation.isPending && <Spinner data-icon="inline-start" />}
            {transition?.label}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/**
 * Assignation par un superviseur : équipe puis agent de cette équipe (l'API refuse un agent
 * hors équipe ou désactivé ; la liste ne propose de toute façon que les membres habilités).
 */
function AssignDialog({
  ticket,
  open,
  onOpenChange,
}: {
  ticket: TicketDetail;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const teams = useQuery({ ...teamsQuery, enabled: open });
  const mutation = useAssignTicket(ticket.id);
  const [teamId, setTeamId] = useState<string | null>(null);
  const [assigneeId, setAssigneeId] = useState<string | null>(null);
  const [reason, setReason] = useState("");
  const [error, setError] = useState<string | null>(null);

  const selectedTeam = teamId ?? ticket.team?.id ?? null;
  const members = teams.data?.find((team) => team.id === selectedTeam)?.members ?? [];

  const reset = () => {
    setTeamId(null);
    setAssigneeId(null);
    setReason("");
    setError(null);
  };

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!assigneeId) {
      setError("Choisissez l'agent qui traitera le ticket.");
      return;
    }

    try {
      const updated = await mutation.mutateAsync({
        assignee_id: assigneeId,
        team_id: selectedTeam !== ticket.team?.id ? selectedTeam : null,
        reason: reason.trim() || null,
        version: ticket.version,
      });
      toast.success(`Ticket assigné à ${updated.assignee?.name ?? "l'agent choisi"}.`);
      reset();
      onOpenChange(false);
    } catch (cause) {
      const field = isApiError(cause)
        ? (cause.firstFieldError("assignee_id") ?? cause.firstFieldError("team_id"))
        : undefined;
      if (field) {
        setError(field);
        return;
      }
      toast.error(ticketActionError(cause));
      onOpenChange(false);
    }
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (!next) reset();
        onOpenChange(next);
      }}
    >
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{ticket.assignee ? "Réassigner le ticket" : "Assigner le ticket"}</DialogTitle>
          <DialogDescription>
            {ticket.assignee
              ? `Actuellement assigné à ${ticket.assignee.name}.`
              : "Ce ticket n'est assigné à personne."}
          </DialogDescription>
        </DialogHeader>

        <form id="ticket-assign" onSubmit={submit} noValidate>
          <FieldGroup>
            <Field>
              <FieldLabel htmlFor="assign-team">Équipe</FieldLabel>
              <Select
                value={selectedTeam ?? undefined}
                onValueChange={(value) => {
                  setTeamId(value);
                  setAssigneeId(null);
                }}
              >
                <SelectTrigger id="assign-team" className="w-full">
                  <SelectValue placeholder={teams.isPending ? "Chargement…" : "Choisir"} />
                </SelectTrigger>
                <SelectContent>
                  {teams.data?.map((team) => (
                    <SelectItem key={team.id} value={team.id}>
                      {team.name}
                      {team.id === ticket.team?.id && " (actuelle)"}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Field>

            <Field data-invalid={error ? true : undefined}>
              <FieldLabel htmlFor="assign-agent">Agent</FieldLabel>
              <Select
                value={assigneeId ?? undefined}
                onValueChange={(value) => {
                  setAssigneeId(value);
                  setError(null);
                }}
                disabled={members.length === 0}
              >
                <SelectTrigger id="assign-agent" className="w-full" aria-invalid={error ? true : undefined}>
                  <SelectValue placeholder={members.length === 0 ? "Aucun agent dans cette équipe" : "Choisir"} />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectLabel>Membres habilités</SelectLabel>
                    {members.map((member) => (
                      <SelectItem key={member.id} value={member.id} disabled={member.id === ticket.assignee?.id}>
                        {member.name}
                        <span className="text-muted-foreground"> @{member.username}</span>
                      </SelectItem>
                    ))}
                  </SelectGroup>
                </SelectContent>
              </Select>
              <FieldError>{error}</FieldError>
            </Field>

            <Field>
              <FieldLabel htmlFor="assign-reason">
                Motif <span className="font-normal text-muted-foreground">(facultatif)</span>
              </FieldLabel>
              <Textarea
                id="assign-reason"
                rows={2}
                maxLength={500}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
              />
            </Field>
          </FieldGroup>
        </form>

        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Annuler
          </Button>
          <Button type="submit" form="ticket-assign" disabled={mutation.isPending}>
            {mutation.isPending && <Spinner data-icon="inline-start" />}
            Assigner
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/**
 * Barre d'actions de la fiche : n'affiche QUE ce que l'API a déclaré permis pour l'utilisateur
 * courant (`allowed_transitions`, `abilities`). Aucune règle de circuit n'est dupliquée ici.
 */
export function TicketActions({ ticket }: { ticket: TicketDetail }) {
  const claim = useClaimTicket(ticket.id);
  const [transition, setTransition] = useState<AllowedTransition | null>(null);
  const [assigning, setAssigning] = useState(false);

  const transitions = ticket.allowed_transitions;
  const nothing = transitions.length === 0 && !ticket.abilities.claim && !ticket.abilities.assign;

  if (nothing) return null;

  const onClaim = async () => {
    try {
      await claim.mutateAsync(ticket.version);
      toast.success("Ticket pris en charge : il vous est assigné.");
    } catch (cause) {
      toast.error(ticketActionError(cause));
    }
  };

  return (
    <div className="flex flex-wrap items-center gap-2">
      {ticket.abilities.claim && (
        <Button onClick={() => void onClaim()} disabled={claim.isPending}>
          {claim.isPending ? <Spinner data-icon="inline-start" /> : <HandIcon data-icon="inline-start" />}
          Prendre en charge
        </Button>
      )}

      {transitions.map((allowed) => {
        const Icon = ICONS[allowed.value];
        const destructive = DESTRUCTIVE_TRANSITIONS.includes(allowed.value) && allowed.value === "cancel";

        return (
          <Button
            key={allowed.value}
            variant={
              destructive ? "ghost" : PRIMARY.includes(allowed.value) && !ticket.abilities.claim ? "default" : "outline"
            }
            className={destructive ? "text-destructive hover:text-destructive" : undefined}
            onClick={() => setTransition(allowed)}
          >
            <Icon data-icon="inline-start" />
            {allowed.label}
          </Button>
        );
      })}

      {ticket.abilities.assign && (
        <Button variant="outline" onClick={() => setAssigning(true)}>
          <UserCogIcon data-icon="inline-start" />
          {ticket.assignee ? "Réassigner" : "Assigner"}
        </Button>
      )}

      <TransitionDialog ticket={ticket} transition={transition} onClose={() => setTransition(null)} />
      {ticket.abilities.assign && <AssignDialog ticket={ticket} open={assigning} onOpenChange={setAssigning} />}
    </div>
  );
}
