"use client";

import { useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Field, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Spinner } from "@/components/ui/spinner";
import { isApiError } from "@/lib/api/errors";

import { meQuery, useSetInitialPassword } from "../api";
import { type PasswordCheck, passwordAcceptable, passwordChecks } from "../password";

import { PasswordChecklist } from "./password-checklist";

type FieldName = "current_password" | "password";

/**
 * Première connexion : le mot de passe temporaire en preuve, puis le mot de passe personnel
 * (mêmes règles qu'ailleurs, vérifiées en direct ; l'API revalide tout, y compris les fuites connues).
 */
export function InitialPasswordForm() {
  const router = useRouter();
  const { data: user } = useQuery(meQuery);
  const save = useSetInitialPassword();
  const [current, setCurrent] = useState("");
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [errors, setErrors] = useState<Partial<Record<FieldName, string>>>({});

  const checks: PasswordCheck[] = [
    ...passwordChecks(password, { confirmation, email: user?.email, name: user?.name }),
    { id: "different", label: "Différent du mot de passe temporaire", ok: password.length > 0 && password !== current },
  ];

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (current === "") {
      setErrors({ current_password: "Saisissez le mot de passe temporaire reçu." });
      return;
    }
    if (!passwordAcceptable(checks)) {
      setErrors({ password: "Le mot de passe ne respecte pas toutes les règles." });
      return;
    }

    try {
      await save.mutateAsync({ current_password: current, password, password_confirmation: confirmation });
      setCurrent("");
      setPassword("");
      setConfirmation("");
      toast.success("Mot de passe enregistré.");
      router.replace("/");
    } catch (cause) {
      if (isApiError(cause) && cause.status === 409) {
        router.replace("/");
        return;
      }
      if (isApiError(cause) && Object.keys(cause.fieldErrors).length > 0) {
        setErrors({
          current_password: cause.firstFieldError("current_password"),
          password: cause.firstFieldError("password"),
        });
        return;
      }
      toast.error(isApiError(cause) ? cause.message : "Une erreur inattendue est survenue.");
    }
  };

  return (
    <Card>
      <CardContent>
        <form onSubmit={submit} noValidate className="grid gap-6">
          <FieldGroup>
            {/* Champ caché pour les gestionnaires de mots de passe : ils associent le nouveau au bon compte. */}
            <input
              type="text"
              className="sr-only"
              tabIndex={-1}
              aria-hidden
              readOnly
              autoComplete="username"
              value={user?.username ?? ""}
            />
            <Field data-invalid={errors.current_password ? true : undefined}>
              <FieldLabel htmlFor="initial-current">Mot de passe temporaire</FieldLabel>
              <Input
                id="initial-current"
                type="password"
                autoComplete="current-password"
                autoFocus
                maxLength={128}
                value={current}
                aria-invalid={errors.current_password ? true : undefined}
                onChange={(event) => {
                  setCurrent(event.target.value);
                  setErrors((previous) => ({ ...previous, current_password: undefined }));
                }}
              />
              <FieldError>{errors.current_password}</FieldError>
            </Field>
            <Field data-invalid={errors.password ? true : undefined}>
              <FieldLabel htmlFor="initial-password">Nouveau mot de passe</FieldLabel>
              <Input
                id="initial-password"
                type="password"
                autoComplete="new-password"
                maxLength={128}
                value={password}
                aria-invalid={errors.password ? true : undefined}
                onChange={(event) => {
                  setPassword(event.target.value);
                  setErrors((previous) => ({ ...previous, password: undefined }));
                }}
              />
            </Field>
            <Field>
              <FieldLabel htmlFor="initial-confirmation">Confirmation</FieldLabel>
              <Input
                id="initial-confirmation"
                type="password"
                autoComplete="new-password"
                maxLength={128}
                value={confirmation}
                onChange={(event) => setConfirmation(event.target.value)}
              />
            </Field>
            <PasswordChecklist checks={checks} />
            <FieldError>{errors.password}</FieldError>
          </FieldGroup>
          <Button type="submit" size="lg" disabled={save.isPending}>
            {save.isPending && <Spinner data-icon="inline-start" />}
            Enregistrer mon mot de passe
          </Button>
        </form>
      </CardContent>
    </Card>
  );
}
