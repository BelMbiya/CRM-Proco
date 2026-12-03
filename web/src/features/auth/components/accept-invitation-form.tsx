"use client";

import { useMutation } from "@tanstack/react-query";
import { CircleCheckIcon, LinkIcon } from "lucide-react";
import Link from "next/link";
import { useEffect, useRef, useState } from "react";

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { api, unwrap } from "@/lib/api/client";
import { isApiError } from "@/lib/api/errors";

import { type InvitationLink, parseInvitationFragment } from "../invitation";
import { passwordAcceptable, passwordChecks } from "../password";

import { PasswordChecklist } from "./password-checklist";

/** Étapes de la page (union discriminée : aucune combinaison incohérente). */
type State = { step: "reading" } | { step: "invalid" } | { step: "form"; link: InvitationLink } | { step: "done" };

/**
 * Activation d'un compte invité : choix du mot de passe, une seule fois, lien valable 48 h.
 */
export function AcceptInvitationForm() {
  const [state, setState] = useState<State>({ step: "reading" });
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [error, setError] = useState<string | null>(null);

  const accept = useMutation({
    mutationFn: (payload: { token: string; email: string; password: string; password_confirmation: string }) =>
      unwrap(api.POST("/invitations/accept", { body: payload })),
  });

  // Lecture unique du fragment (système externe : l'URL), puis effacement de la barre d'adresse
  // pour que le jeton ne reste ni dans l'historique ni sur une capture d'écran.
  // La lecture est mémorisée : en développement, React exécute l'effet deux fois (StrictMode) et
  // le second passage trouverait un fragment déjà effacé.
  const parsed = useRef<InvitationLink | null | undefined>(undefined);
  useEffect(() => {
    if (parsed.current === undefined) {
      parsed.current = parseInvitationFragment(window.location.hash);
      window.history.replaceState(null, "", window.location.pathname);
    }
    const link = parsed.current;
    setState(link ? { step: "form", link } : { step: "invalid" });
  }, []);

  if (state.step === "reading") return <Skeleton className="h-64 w-full" />;

  if (state.step === "invalid") {
    return (
      <Alert variant="destructive">
        <LinkIcon />
        <AlertTitle>Lien d&apos;invitation invalide</AlertTitle>
        <AlertDescription>
          Ouvrez le lien complet reçu par e-mail. S&apos;il a expiré (48 h), demandez une nouvelle invitation à votre
          administrateur.
        </AlertDescription>
      </Alert>
    );
  }

  if (state.step === "done") {
    return (
      <div className="grid gap-6">
        <Alert>
          <CircleCheckIcon />
          <AlertTitle>Compte activé</AlertTitle>
          <AlertDescription>Votre mot de passe est enregistré. Vous pouvez vous connecter.</AlertDescription>
        </Alert>
        <Button asChild size="lg">
          <Link href="/connexion">Se connecter</Link>
        </Button>
      </div>
    );
  }

  const { link } = state;
  const checks = passwordChecks(password, { confirmation, email: link.email });

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!passwordAcceptable(checks)) {
      setError("Le mot de passe ne respecte pas toutes les règles.");
      return;
    }

    try {
      await accept.mutateAsync({ ...link, password, password_confirmation: confirmation });
      setPassword("");
      setConfirmation("");
      setState({ step: "done" });
    } catch (cause) {
      if (isApiError(cause) && cause.status === 403) {
        setState({ step: "invalid" });
      } else {
        setError(
          isApiError(cause)
            ? (cause.firstFieldError("password") ?? cause.message)
            : "Une erreur inattendue est survenue.",
        );
      }
    }
  };

  return (
    <form onSubmit={submit} noValidate className="grid gap-6">
      <FieldGroup>
        <Field>
          <FieldLabel htmlFor="invitation-email">Adresse e-mail</FieldLabel>
          <Input id="invitation-email" value={link.email} readOnly autoComplete="username" />
        </Field>
        <Field data-invalid={error ? true : undefined}>
          <FieldLabel htmlFor="invitation-password">Mot de passe</FieldLabel>
          <Input
            id="invitation-password"
            type="password"
            autoComplete="new-password"
            maxLength={128}
            value={password}
            aria-invalid={error ? true : undefined}
            onChange={(event) => {
              setPassword(event.target.value);
              setError(null);
            }}
          />
        </Field>
        <Field>
          <FieldLabel htmlFor="invitation-confirmation">Confirmation</FieldLabel>
          <Input
            id="invitation-confirmation"
            type="password"
            autoComplete="new-password"
            maxLength={128}
            value={confirmation}
            onChange={(event) => {
              setConfirmation(event.target.value);
              setError(null);
            }}
          />
        </Field>
        <PasswordChecklist checks={checks} />
        <FieldError>{error}</FieldError>
      </FieldGroup>

      <Button type="submit" size="lg" disabled={accept.isPending}>
        {accept.isPending && <Spinner data-icon="inline-start" />}
        Activer mon compte
      </Button>
    </form>
  );
}
