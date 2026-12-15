"use client";

import { PhoneForwardedIcon, UserCheckIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";

import { Button } from "@/components/ui/button";
import { Field, FieldError, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Spinner } from "@/components/ui/spinner";
import { useCustomerLanguages } from "@/components/brand/branding-context";
import { useLookupCustomer } from "@/features/customers/api";
import { languageLabel } from "@/features/customers/languages";
import { looksLikePhone } from "@/features/customers/model";
import { isApiError } from "@/lib/api/errors";

import { type CallSession, useDialNumber } from "../api";

/**
 * Saisir un numéro au poste d'appel : un numéro hors liste, ou un autre numéro donné par le client.
 * Le serveur l'ajoute à la base de l'agent s'il n'y est pas (celui d'un collègue reste au collègue),
 * refuse un numéro clos ou en ligne chez un collègue, et l'ouvre pour l'agent comme « Appel suivant ».
 * Numéro connu du CRM : l'identité de la fiche est reconnue pendant la frappe et reprise
 * automatiquement (le serveur la fait foi de toute façon).
 */
export function DialForm({
  campaignId,
  onOpened,
  onTyping,
}: {
  campaignId: string;
  onOpened: (session: CallSession) => void;
  /** Un numéro est saisi : le poste met alors « Appel suivant » en retrait. */
  onTyping: (typing: boolean) => void;
}) {
  const dial = useDialNumber(campaignId);
  const [phone, setPhone] = useState("");
  const [name, setName] = useState("");
  const [error, setError] = useState<string | null>(null);
  const lookup = useLookupCustomer();
  const languages = useCustomerLanguages();
  const timer = useRef<number | undefined>(undefined);
  const [lookedUp, setLookedUp] = useState<string | null>(null);
  /** Saisie que le serveur a refusée comme numéro (le message disparaît dès qu'elle change). */
  const [rejected, setRejected] = useState<string | null>(null);
  const typed = phone.trim() !== "";
  const unusable = rejected !== null && rejected === phone.trim();
  const known = lookedUp === phone.trim() ? (lookup.data ?? null) : null;
  /** Fiche au nom provisoire : le vrai nom peut être saisi, il complètera la fiche. */
  const identified = known !== null && !known.name_pending;

  useEffect(() => () => window.clearTimeout(timer.current), []);

  // Recherche de la fiche après une courte pause de frappe (pas une requête par touche).
  const changePhone = (value: string) => {
    setPhone(value);
    setError(null);
    onTyping(value.trim() !== "");
    window.clearTimeout(timer.current);
    if (!looksLikePhone(value)) return;
    timer.current = window.setTimeout(() => {
      lookup.mutate(value.trim(), {
        onSuccess: () => setLookedUp(value.trim()),
        // Seul un refus du numéro lui-même est signalé (une coupure réseau ne l'accuse pas).
        onError: (cause) => {
          if (isApiError(cause) && cause.fieldErrors.phone) setRejected(value.trim());
        },
      });
    }, 400);
  };

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    if (!looksLikePhone(phone)) {
      setError("Numéro de téléphone invalide.");
      return;
    }
    setError(null);
    dial.mutate(
      { phone: phone.trim(), name: identified ? null : name.trim() || null },
      {
        onSuccess: (session) => {
          changePhone("");
          setName("");
          setLookedUp(null);
          onOpened(session);
        },
        onError: (cause) =>
          setError(
            isApiError(cause)
              ? (cause.fieldErrors.phone?.[0] ?? cause.detail ?? cause.message)
              : "Impossible d'ouvrir ce numéro.",
          ),
      },
    );
  };

  return (
    <form onSubmit={submit} noValidate className="grid w-full max-w-md gap-3 text-left">
      <div className="grid gap-3 sm:grid-cols-[1fr_1fr]">
        <Field data-invalid={error ? true : undefined}>
          <FieldLabel htmlFor="dial-phone">Numéro</FieldLabel>
          <Input
            id="dial-phone"
            inputMode="tel"
            autoComplete="off"
            placeholder="081 234 5678"
            className="font-mono"
            value={phone}
            aria-invalid={error ? true : undefined}
            onChange={(event) => changePhone(event.target.value)}
          />
        </Field>
        {identified ? (
          <div className="grid content-start gap-2" role="status">
            <span className="text-sm font-medium">Client connu</span>
            <p className="flex h-9 items-center gap-2 rounded-md border border-success/40 bg-success/10 px-3 text-sm">
              <UserCheckIcon className="size-4 shrink-0 text-success" aria-hidden />
              <span className="truncate font-medium">{known.name}</span>
              {known.preferred_language && (
                <span className="shrink-0 text-xs text-muted-foreground">
                  · {languageLabel(languages, known.preferred_language)}
                </span>
              )}
            </p>
          </div>
        ) : (
          <Field>
            <FieldLabel htmlFor="dial-name">Nom (facultatif)</FieldLabel>
            <Input
              id="dial-name"
              autoComplete="off"
              maxLength={120}
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
            {known && (
              <p className="text-xs text-muted-foreground">
                Numéro déjà enregistré, sans nom : saisissez-le si vous le connaissez.
              </p>
            )}
          </Field>
        )}
      </div>
      {unusable && !error && (
        <p role="status" className="text-sm text-muted-foreground">
          Ce numéro n&apos;existe pas sous cette forme : vérifiez les chiffres (ex. 081 234 5678, ou +33… pour un autre
          pays).
        </p>
      )}
      <FieldError>{error}</FieldError>
      <div className="flex flex-wrap gap-2">
        <Button type="submit" size="lg" variant={typed ? "default" : "outline"} disabled={dial.isPending || !typed}>
          {dial.isPending ? <Spinner data-icon="inline-start" /> : <PhoneForwardedIcon data-icon="inline-start" />}
          Appeler ce numéro
        </Button>
        {typed && (
          <Button
            type="button"
            size="lg"
            variant="ghost"
            disabled={dial.isPending}
            onClick={() => {
              changePhone("");
              setName("");
            }}
          >
            Effacer
          </Button>
        )}
      </div>
    </form>
  );
}
