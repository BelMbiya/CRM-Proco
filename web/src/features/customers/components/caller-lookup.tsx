"use client";

import { PhoneIcon, SearchIcon } from "lucide-react";
import { useState } from "react";

import { Button } from "@/components/ui/button";
import { Field, FieldDescription, FieldError, FieldLabel } from "@/components/ui/field";
import { InputGroup, InputGroupAddon, InputGroupInput } from "@/components/ui/input-group";
import { Spinner } from "@/components/ui/spinner";
import { isApiError } from "@/lib/api/errors";

import { useLookupCustomer } from "../api";
import { type Customer, looksLikePhone } from "../model";

/**
 * Identification de l'appelant : l'agent tape le numéro affiché sur son téléphone, dans n'importe
 * quel format. Trouvé → fiche ; inconnu → création pré-remplie. Entrée suffit (pas de souris).
 */
export function CallerLookup({
  initialPhone = "",
  autoFocus = false,
  onFound,
  onNotFound,
}: {
  initialPhone?: string;
  autoFocus?: boolean;
  onFound: (customer: Customer) => void;
  onNotFound: (phone: string) => void;
}) {
  const [phone, setPhone] = useState(initialPhone);
  const [error, setError] = useState<string | null>(null);
  const lookup = useLookupCustomer();

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const value = phone.trim();

    if (!looksLikePhone(value)) {
      setError("Saisissez un numéro complet, par exemple 081 234 5678.");
      return;
    }

    setError(null);

    try {
      const customer = await lookup.mutateAsync(value);
      if (customer) onFound(customer);
      else onNotFound(value);
    } catch (cause) {
      setError(
        isApiError(cause) ? (cause.firstFieldError("phone") ?? cause.message) : "Une erreur inattendue est survenue.",
      );
    }
  };

  return (
    <form onSubmit={submit} noValidate className="grid gap-3">
      <Field data-invalid={error ? true : undefined}>
        <FieldLabel htmlFor="caller-phone">Numéro de l&apos;appelant</FieldLabel>
        <div className="flex flex-col gap-2 sm:flex-row">
          <InputGroup className="h-11 sm:flex-1">
            <InputGroupAddon>
              <PhoneIcon />
            </InputGroupAddon>
            <InputGroupInput
              id="caller-phone"
              inputMode="tel"
              autoComplete="off"
              autoFocus={autoFocus}
              placeholder="081 234 5678"
              className="font-mono text-base tracking-wide"
              maxLength={30}
              value={phone}
              aria-invalid={error ? true : undefined}
              onChange={(event) => {
                setPhone(event.target.value);
                if (error) setError(null);
              }}
            />
          </InputGroup>
          <Button type="submit" size="lg" className="h-11" disabled={lookup.isPending}>
            {lookup.isPending ? <Spinner data-icon="inline-start" /> : <SearchIcon data-icon="inline-start" />}
            Identifier
          </Button>
        </div>
        <FieldDescription>Tous les formats sont acceptés : 081…, +243…, 00243…</FieldDescription>
        <FieldError>{error}</FieldError>
      </Field>
    </form>
  );
}
