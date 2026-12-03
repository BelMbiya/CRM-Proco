"use client";

import { CheckIcon, CopyIcon, KeyRoundIcon, TriangleAlertIcon } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";

const expiry = new Intl.DateTimeFormat("fr-FR", { dateStyle: "long", timeStyle: "short" });

export type TemporaryCredentials = { login: string; password: string; expiresAt: string };

/**
 * Identifiants d'un compte au mot de passe temporaire, montrés une seule fois à l'administrateur :
 * il les transmet de vive voix ou en main propre. Le mot de passe n'est jamais relu ensuite.
 */
export function TemporaryPasswordReveal({ credentials }: { credentials: TemporaryCredentials }) {
  const [copied, setCopied] = useState<"login" | "password" | null>(null);

  const copy = (what: "login" | "password", value: string) =>
    navigator.clipboard
      .writeText(value)
      .then(() => setCopied(what))
      .catch(() => toast.error("Copie impossible : notez-le à la main."));

  return (
    <div className="grid gap-4">
      <dl className="grid gap-3 rounded-lg border bg-muted/40 p-4">
        {(
          [
            { key: "login", label: "Identifiant", value: credentials.login },
            { key: "password", label: "Mot de passe temporaire", value: credentials.password },
          ] as const
        ).map((row) => (
          <div key={row.key} className="flex items-center justify-between gap-3">
            <div className="grid min-w-0 gap-0.5">
              <dt className="text-xs text-muted-foreground">{row.label}</dt>
              <dd
                className={
                  row.key === "password"
                    ? "font-mono text-lg font-semibold tracking-wider break-all select-all"
                    : "truncate font-medium"
                }
              >
                {row.value}
              </dd>
            </div>
            <Button
              type="button"
              variant="outline"
              size="sm"
              aria-label={`Copier ${row.key === "password" ? "le mot de passe" : "l'identifiant"}`}
              onClick={() => void copy(row.key, row.value)}
            >
              {copied === row.key ? <CheckIcon data-icon="inline-start" /> : <CopyIcon data-icon="inline-start" />}
              {copied === row.key ? "Copié" : "Copier"}
            </Button>
          </div>
        ))}
      </dl>

      <Alert>
        <TriangleAlertIcon />
        <AlertDescription>
          Ce mot de passe ne sera plus affiché. Transmettez-le en main propre (jamais par une messagerie). Il est
          valable jusqu&apos;au {expiry.format(new Date(credentials.expiresAt))} et devra être changé à la première
          connexion.
        </AlertDescription>
      </Alert>
      <p className="flex items-center gap-2 text-xs text-muted-foreground">
        <KeyRoundIcon className="size-3.5" aria-hidden />
        Perdu ou expiré : réinitialisez-le depuis la fiche de l&apos;utilisateur.
      </p>
    </div>
  );
}
