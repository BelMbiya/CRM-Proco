"use client";

import { useQuery } from "@tanstack/react-query";
import { KeySquareIcon, RefreshCwIcon, TriangleAlertIcon } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardAction, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Field, FieldError, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Spinner } from "@/components/ui/spinner";
import { meQuery, useRegenerateRecoveryCodes } from "@/features/auth/api";
import { RecoveryCodesList } from "@/features/auth/components/recovery-codes-list";
import { isApiError } from "@/lib/api/errors";
import { cn } from "@/lib/utils";

/** Seuil à partir duquel on invite à régénérer : il faut garder une marge pour se dépanner. */
const LOW_THRESHOLD = 2;

type Step = { step: "confirm" } | { step: "codes"; codes: string[]; saved: boolean };

/**
 * Codes de récupération : combien il en reste, et régénération à volonté. Chaque nouveau jeu
 * invalide tous les précédents (même non utilisés) — c'est ce qui rend un ancien fichier égaré inoffensif.
 */
export function RecoveryCodesCard() {
  const { data: user } = useQuery(meQuery);
  const [open, setOpen] = useState(false);

  if (!user?.two_factor.enabled) return null;

  const remaining = user.two_factor.recovery_codes_remaining;
  const low = remaining <= LOW_THRESHOLD;

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <KeySquareIcon className="size-5 text-muted-foreground" aria-hidden />
          Codes de récupération
        </CardTitle>
        <CardDescription className={cn(low && "text-destructive")}>
          {low && <TriangleAlertIcon className="mr-1 inline size-4 align-text-bottom" aria-hidden />}
          {remaining === 0
            ? "Aucun code restant : générez-en de nouveaux pour ne pas perdre l'accès à votre compte."
            : `${remaining} code${remaining > 1 ? "s" : ""} encore utilisable${remaining > 1 ? "s" : ""}, chacun une seule fois, si vous n'avez plus votre téléphone.`}
        </CardDescription>
        <CardAction>
          <Button variant={low ? "default" : "outline"} onClick={() => setOpen(true)}>
            <RefreshCwIcon data-icon="inline-start" />
            Générer de nouveaux codes
          </Button>
        </CardAction>
      </CardHeader>
      {open && <RegenerateDialog email={user.email} onClose={() => setOpen(false)} />}
    </Card>
  );
}

function RegenerateDialog({ email, onClose }: { email: string; onClose: () => void }) {
  const regenerate = useRegenerateRecoveryCodes();
  const [state, setState] = useState<Step>({ step: "confirm" });
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    try {
      const codes = await regenerate.mutateAsync(password);
      setPassword("");
      setState({ step: "codes", codes, saved: false });
      toast.success("Nouveaux codes générés. Les anciens ne fonctionnent plus.");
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
      open
      onOpenChange={(next) => {
        // Codes affichés : on ne ferme qu'après confirmation explicite de leur enregistrement.
        if (!next && (state.step === "confirm" || state.saved)) onClose();
      }}
    >
      <DialogContent className="sm:max-w-lg">
        {state.step === "confirm" ? (
          <>
            <DialogHeader>
              <DialogTitle>Générer de nouveaux codes</DialogTitle>
              <DialogDescription>Confirmez avec votre mot de passe.</DialogDescription>
            </DialogHeader>
            <Alert>
              <TriangleAlertIcon />
              <AlertDescription>
                Tous vos codes actuels, y compris ceux déjà téléchargés ou imprimés, cesseront immédiatement de
                fonctionner.
              </AlertDescription>
            </Alert>
            <form id="regenerate-codes" onSubmit={submit} noValidate>
              <Field data-invalid={error ? true : undefined}>
                <FieldLabel htmlFor="regenerate-password">Mot de passe</FieldLabel>
                <Input
                  id="regenerate-password"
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
              <Button variant="outline" onClick={onClose}>
                Annuler
              </Button>
              <Button type="submit" form="regenerate-codes" disabled={regenerate.isPending || password === ""}>
                {regenerate.isPending && <Spinner data-icon="inline-start" />}
                Générer
              </Button>
            </DialogFooter>
          </>
        ) : (
          <>
            <DialogHeader>
              <DialogTitle>Vos nouveaux codes de récupération</DialogTitle>
              <DialogDescription>
                Enregistrez-les maintenant : <strong>ils ne seront plus jamais affichés.</strong>
              </DialogDescription>
            </DialogHeader>
            <RecoveryCodesList codes={state.codes} email={email} />
            <div className="flex items-center gap-2">
              <Checkbox
                id="codes-saved"
                checked={state.saved}
                onCheckedChange={(value) => setState({ ...state, saved: value === true })}
              />
              <Label htmlFor="codes-saved">J&apos;ai enregistré mes nouveaux codes</Label>
            </div>
            <DialogFooter>
              <Button disabled={!state.saved} onClick={onClose}>
                Terminer
              </Button>
            </DialogFooter>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}
