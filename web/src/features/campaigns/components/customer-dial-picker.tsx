"use client";

import { useQuery } from "@tanstack/react-query";
import { PhoneOutgoingIcon, SearchIcon, UserRoundIcon } from "lucide-react";
import { useEffect, useState } from "react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, FieldError, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Spinner } from "@/components/ui/spinner";
import { customersQuery } from "@/features/customers/api";
import { looksLikePhone, primaryPhone } from "@/features/customers/model";
import { isApiError } from "@/lib/api/errors";

import { type CallSession, useDialNumber } from "../api";

const MIN_SEARCH = 2;
const MAX_RESULTS = 6;
const DEBOUNCE_MS = 300;

/**
 * Appel direct d'un client du CRM, hors base (US-B5) : recherche par nom ou e-mail, un clic sur un
 * numéro ouvre l'appel. Le numéro appartient-il à la base d'un collègue ? L'appel est permis, le
 * numéro reste dans sa base et l'appel est tracé au nom de l'agent (règle portée par le serveur).
 *
 * Un numéro tapé ici n'est PAS envoyé en recherche (il apparaîtrait dans l'URL) : il passe par la
 * saisie « numéro » ci-dessous, qui identifie le client par une requête POST.
 */
export function CustomerDialPicker({
  campaignId,
  onOpened,
  onTyping,
}: {
  campaignId: string;
  onOpened: (session: CallSession) => void;
  onTyping: (typing: boolean) => void;
}) {
  const [text, setText] = useState("");
  const [search, setSearch] = useState("");
  const [error, setError] = useState<string | null>(null);
  const dial = useDialNumber(campaignId);
  const trimmed = text.trim();
  const phoneLike = looksLikePhone(trimmed);

  // Une requête après une courte pause de frappe, jamais une par touche.
  useEffect(() => {
    const timer = window.setTimeout(() => setSearch(phoneLike ? "" : trimmed), DEBOUNCE_MS);
    return () => window.clearTimeout(timer);
  }, [trimmed, phoneLike]);

  const enabled = search.length >= MIN_SEARCH;
  const results = useQuery({ ...customersQuery({ search, page: 1 }), enabled });
  const customers = enabled ? (results.data?.data ?? []).slice(0, MAX_RESULTS) : [];

  const change = (value: string) => {
    setText(value);
    setError(null);
    onTyping(value.trim() !== "");
  };

  const call = (phone: string) => {
    setError(null);
    dial.mutate(
      { phone, name: null },
      {
        onSuccess: (session) => {
          change("");
          setSearch("");
          onOpened(session);
        },
        onError: (cause) =>
          setError(isApiError(cause) ? (cause.detail ?? cause.message) : "Impossible d'ouvrir ce numéro."),
      },
    );
  };

  return (
    <div className="grid w-full max-w-md gap-2 text-left">
      <Field data-invalid={error ? true : undefined}>
        <FieldLabel htmlFor="dial-customer">Appeler un client du CRM</FieldLabel>
        <div className="relative">
          <SearchIcon
            className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden
          />
          <Input
            id="dial-customer"
            type="search"
            autoComplete="off"
            placeholder="Nom ou e-mail du client"
            className="pl-8"
            value={text}
            maxLength={160}
            onChange={(event) => change(event.target.value)}
          />
        </div>
      </Field>

      {phoneLike && (
        <p role="status" className="text-xs text-muted-foreground">
          C&apos;est un numéro : saisissez-le dans « Numéro » ci-dessous, le client sera reconnu.
        </p>
      )}
      {!phoneLike && trimmed.length > 0 && trimmed.length < MIN_SEARCH && (
        <p className="text-xs text-muted-foreground">Encore {MIN_SEARCH - trimmed.length} caractère(s)…</p>
      )}

      {enabled && (
        <div aria-live="polite" aria-busy={results.isFetching}>
          {results.isPending ? (
            <p className="flex items-center gap-2 py-2 text-sm text-muted-foreground">
              <Spinner /> Recherche…
            </p>
          ) : results.isError ? (
            <p className="py-2 text-sm text-destructive">Recherche impossible pour le moment.</p>
          ) : customers.length === 0 ? (
            <p className="py-2 text-sm text-muted-foreground">Aucun client ne correspond à « {search} ».</p>
          ) : (
            <ul className="divide-y rounded-md border" aria-label="Clients trouvés">
              {customers.map((customer) => {
                const phones = customer.phones ?? [];
                const main = primaryPhone(customer);
                return (
                  <li key={customer.id} className="grid gap-1.5 px-3 py-2">
                    <span className="flex items-center gap-2 text-sm font-medium">
                      <UserRoundIcon className="size-4 shrink-0 text-muted-foreground" aria-hidden />
                      <span className="truncate">{customer.name}</span>
                      {customer.name_pending && <Badge variant="outline">nom à compléter</Badge>}
                    </span>
                    {phones.length === 0 ? (
                      <span className="text-xs text-muted-foreground">Aucun numéro sur la fiche.</span>
                    ) : (
                      <span className="flex flex-wrap gap-1.5">
                        {[...phones]
                          .sort((a, b) => Number(b === main) - Number(a === main))
                          .map((phone) => (
                            <Button
                              key={phone.number}
                              type="button"
                              size="sm"
                              variant={phone === main ? "default" : "outline"}
                              disabled={dial.isPending}
                              onClick={() => call(phone.number)}
                              aria-label={`Appeler ${customer.name} au ${phone.display}`}
                            >
                              <PhoneOutgoingIcon data-icon="inline-start" />
                              <span className="font-mono">{phone.display}</span>
                            </Button>
                          ))}
                      </span>
                    )}
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      )}
      <FieldError>{error}</FieldError>
    </div>
  );
}
