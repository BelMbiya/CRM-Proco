"use client";

import { useQuery } from "@tanstack/react-query";
import { KeyRoundIcon, LaptopIcon, LogOutIcon, MonitorSmartphoneIcon, ShieldCheckIcon } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { toast } from "sonner";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardAction,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Field, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { meQuery } from "@/features/auth/api";
import { PasswordChecklist } from "@/features/auth/components/password-checklist";
import { passwordAcceptable, passwordChecks } from "@/features/auth/password";
import { isApiError } from "@/lib/api/errors";
import { formatDateTime, formatRelative } from "@/lib/format/date";

import { NotificationPreferencesCard } from "./notification-preferences-card";
import { RecoveryCodesCard } from "./recovery-codes-card";
import { sessionsQuery, useChangePassword, useRevokeOtherSessions, useRevokeSession } from "../api";

function PasswordCard() {
  const { data: user } = useQuery(meQuery);
  const change = useChangePassword();
  const [current, setCurrent] = useState("");
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [errors, setErrors] = useState<{ current?: string; password?: string }>({});

  const checks = passwordChecks(password, { confirmation, email: user?.email, name: user?.name });

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (current === "") {
      setErrors({ current: "Saisissez votre mot de passe actuel." });
      return;
    }
    if (!passwordAcceptable(checks)) {
      setErrors({ password: "Le nouveau mot de passe ne respecte pas toutes les règles." });
      return;
    }

    try {
      await change.mutateAsync({ current_password: current, password, password_confirmation: confirmation });
      setCurrent("");
      setPassword("");
      setConfirmation("");
      setErrors({});
      toast.success("Mot de passe modifié. Vos autres sessions ont été fermées.");
    } catch (error) {
      if (isApiError(error) && (error.firstFieldError("current_password") || error.firstFieldError("password"))) {
        setErrors({ current: error.firstFieldError("current_password"), password: error.firstFieldError("password") });
      } else {
        toast.error(isApiError(error) ? error.message : "Une erreur inattendue est survenue.");
      }
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <KeyRoundIcon className="size-4 text-muted-foreground" aria-hidden />
          Mot de passe
        </CardTitle>
        <CardDescription>
          Après le changement, toutes vos autres sessions sont fermées ; celle-ci reste ouverte.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <form id="password-change" onSubmit={submit} noValidate>
          <FieldGroup>
            <Field data-invalid={errors.current ? true : undefined}>
              <FieldLabel htmlFor="password-current">Mot de passe actuel</FieldLabel>
              <Input
                id="password-current"
                type="password"
                autoComplete="current-password"
                value={current}
                aria-invalid={errors.current ? true : undefined}
                onChange={(event) => setCurrent(event.target.value)}
              />
              <FieldError>{errors.current}</FieldError>
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field data-invalid={errors.password ? true : undefined}>
                <FieldLabel htmlFor="password-new">Nouveau mot de passe</FieldLabel>
                <Input
                  id="password-new"
                  type="password"
                  autoComplete="new-password"
                  maxLength={128}
                  value={password}
                  aria-invalid={errors.password ? true : undefined}
                  onChange={(event) => setPassword(event.target.value)}
                />
              </Field>
              <Field>
                <FieldLabel htmlFor="password-confirmation">Confirmation</FieldLabel>
                <Input
                  id="password-confirmation"
                  type="password"
                  autoComplete="new-password"
                  maxLength={128}
                  value={confirmation}
                  onChange={(event) => setConfirmation(event.target.value)}
                />
              </Field>
            </div>
            <PasswordChecklist checks={checks} />
            <FieldError>{errors.password}</FieldError>
          </FieldGroup>
        </form>
      </CardContent>
      <CardFooter className="justify-end">
        <Button type="submit" form="password-change" disabled={change.isPending}>
          {change.isPending && <Spinner data-icon="inline-start" />}
          Changer le mot de passe
        </Button>
      </CardFooter>
    </Card>
  );
}

/** Confirmation par mot de passe avant de fermer toutes les autres sessions. */
function RevokeOthersDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
  const revoke = useRevokeOtherSessions();
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    try {
      await revoke.mutateAsync(password);
      toast.success("Toutes vos autres sessions ont été fermées.");
      setPassword("");
      onOpenChange(false);
    } catch (cause) {
      setError(
        isApiError(cause)
          ? (cause.firstFieldError("password") ?? cause.message)
          : "Une erreur inattendue est survenue.",
      );
    }
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (!next) {
          setPassword("");
          setError(null);
        }
        onOpenChange(next);
      }}
    >
      <DialogContent className="sm:max-w-sm">
        <DialogHeader>
          <DialogTitle>Fermer les autres sessions</DialogTitle>
          <DialogDescription>Confirmez avec votre mot de passe. Cette session reste ouverte.</DialogDescription>
        </DialogHeader>
        <form id="revoke-others" onSubmit={submit} noValidate>
          <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor="revoke-password">Mot de passe</FieldLabel>
            <Input
              id="revoke-password"
              type="password"
              autoComplete="current-password"
              value={password}
              aria-invalid={error ? true : undefined}
              onChange={(event) => {
                setPassword(event.target.value);
                setError(null);
              }}
            />
            <FieldError>{error}</FieldError>
          </Field>
        </form>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Annuler
          </Button>
          <Button
            type="submit"
            form="revoke-others"
            variant="destructive"
            disabled={revoke.isPending || password === ""}
          >
            {revoke.isPending && <Spinner data-icon="inline-start" />}
            Fermer les sessions
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function SessionsCard() {
  const sessions = useQuery(sessionsQuery);
  const revoke = useRevokeSession();
  const [revokingOthers, setRevokingOthers] = useState(false);
  const others = sessions.data?.filter((session) => !session.is_current).length ?? 0;

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <MonitorSmartphoneIcon className="size-4 text-muted-foreground" aria-hidden />
          Sessions actives
        </CardTitle>
        <CardDescription>
          Appareils connectés à votre compte. Une session inactive 30 minutes se ferme d&apos;elle-même.
        </CardDescription>
        {others > 0 && (
          <CardAction>
            <Button variant="outline" size="sm" onClick={() => setRevokingOthers(true)}>
              <LogOutIcon data-icon="inline-start" />
              Fermer les autres
            </Button>
          </CardAction>
        )}
      </CardHeader>
      <CardContent>
        {sessions.isPending ? (
          <div className="grid gap-2">
            <Skeleton className="h-14 w-full" />
            <Skeleton className="h-14 w-full" />
          </div>
        ) : sessions.isError ? (
          <p className="text-sm text-destructive">{sessions.error.message}</p>
        ) : (
          <ul className="divide-y">
            {sessions.data.map((session) => (
              <li key={session.id} className="flex items-center gap-3 py-3">
                <LaptopIcon className="size-5 shrink-0 text-muted-foreground" aria-hidden />
                <div className="grid min-w-0 flex-1 leading-tight">
                  <span className="flex items-center gap-2 font-medium">
                    {session.browser} · {session.platform}
                    {session.is_current && (
                      <Badge variant="secondary" className="bg-success/12 text-success">
                        Cette session
                      </Badge>
                    )}
                  </span>
                  <span className="text-xs text-muted-foreground">
                    <span className="font-mono">{session.ip_address}</span> · active{" "}
                    <time dateTime={session.last_active_at} title={formatDateTime(session.last_active_at)}>
                      {formatRelative(session.last_active_at)}
                    </time>
                  </span>
                </div>
                {!session.is_current && (
                  <Button
                    variant="ghost"
                    size="sm"
                    disabled={revoke.isPending}
                    onClick={() =>
                      revoke.mutate(session.id, {
                        onSuccess: () => toast.success("Session fermée."),
                        onError: (error) => toast.error(isApiError(error) ? error.message : "Fermeture impossible."),
                      })
                    }
                  >
                    Fermer
                  </Button>
                )}
              </li>
            ))}
          </ul>
        )}
      </CardContent>
      <RevokeOthersDialog open={revokingOthers} onOpenChange={setRevokingOthers} />
    </Card>
  );
}

/** Sécurité du compte (US-0.4, US-0.8) : mot de passe, sessions, lien vers la 2FA. */
export function AccountSecurityPage() {
  return (
    <div className="mx-auto grid max-w-3xl gap-6">
      <header className="flex flex-wrap items-end justify-between gap-4">
        <div className="grid gap-1">
          <h1 className="text-2xl font-semibold tracking-tight">Sécurité du compte</h1>
          <p className="text-muted-foreground">Mot de passe, appareils connectés et double authentification.</p>
        </div>
        <Button asChild variant="outline">
          <Link href="/securite/double-authentification">
            <ShieldCheckIcon data-icon="inline-start" />
            Double authentification
          </Link>
        </Button>
      </header>
      <PasswordCard />
      <RecoveryCodesCard />
      <SessionsCard />
      <NotificationPreferencesCard />
    </div>
  );
}
