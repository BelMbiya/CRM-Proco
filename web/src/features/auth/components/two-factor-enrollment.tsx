"use client";

import { useQuery } from "@tanstack/react-query";
import { REGEXP_ONLY_DIGITS } from "input-otp";
import { AlertCircleIcon, CheckIcon, CopyIcon, DownloadIcon, ShieldCheckIcon } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useReducer, useRef } from "react";
import { toast } from "sonner";

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Field, FieldError, FieldLabel } from "@/components/ui/field";
import { InputOTP, InputOTPGroup, InputOTPSeparator, InputOTPSlot } from "@/components/ui/input-otp";
import { Label } from "@/components/ui/label";
import { Spinner } from "@/components/ui/spinner";
import { meQuery, useConfirmTwoFactorEnrollment, useStartTwoFactorEnrollment } from "@/features/auth/api";
import {
  TOTP_LENGTH,
  initialEnrollmentState,
  transition,
} from "@/features/auth/machines/two-factor-enrollment-machine";
import { isApiError } from "@/lib/api/errors";

/** Secret affiché par groupes de 4 caractères pour une saisie manuelle sans erreur. */
function formatSecret(secret: string): string {
  return secret.match(/.{1,4}/g)?.join(" ") ?? secret;
}

function verificationError(error: unknown): string {
  if (!isApiError(error)) return "Une erreur inattendue est survenue.";
  if (error.status === 429) return "Trop de tentatives. Patientez une minute.";

  return error.firstFieldError("code") ?? error.message;
}

export function TwoFactorEnrollment() {
  const router = useRouter();
  const { data: user } = useQuery(meQuery);
  const start = useStartTwoFactorEnrollment();
  const confirm = useConfirmTwoFactorEnrollment();
  const [state, dispatch] = useReducer(transition, initialEnrollmentState);
  const inflight = useRef(false);

  useEffect(() => {
    if (state.step === "done") router.replace("/");
  }, [state.step, router]);

  async function begin() {
    if (state.step !== "intro" || state.starting) return;
    dispatch({ type: "START" });

    try {
      dispatch({ type: "STARTED", setup: await start.mutateAsync() });
    } catch (error) {
      dispatch({ type: "START_FAILED" });
      toast.error(isApiError(error) ? error.message : "Impossible de démarrer l'activation.");
    }
  }

  async function verify(completedCode?: string) {
    if (state.step !== "scan" || inflight.current) return;

    const code = completedCode ?? state.code;
    if (code.length !== TOTP_LENGTH) return;

    inflight.current = true;
    if (completedCode !== undefined) dispatch({ type: "CODE_CHANGED", code: completedCode });
    dispatch({ type: "VERIFY" });

    try {
      dispatch({ type: "VERIFIED", recoveryCodes: await confirm.mutateAsync(code) });
    } catch (error) {
      dispatch({ type: "VERIFY_FAILED", error: verificationError(error) });
    } finally {
      inflight.current = false;
    }
  }

  if (!user || state.step === "done") return null;

  // Étape « codes de récupération » d'abord : le profil passe à « 2FA active » dès la confirmation,
  // mais les codes doivent rester affichés jusqu'à ce que l'utilisateur confirme les avoir enregistrés.
  if (state.step === "recovery") {
    const text = `Codes de récupération — ${user.email}\n\n${state.recoveryCodes.join("\n")}\n`;

    return (
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <ShieldCheckIcon className="size-5 text-success" aria-hidden />
            Double authentification activée
          </CardTitle>
          <CardDescription>
            Conservez ces codes de récupération en lieu sûr. Ils permettent de vous connecter si vous perdez votre
            téléphone. <strong>Ils ne seront plus jamais affichés.</strong>
          </CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4">
          <ul className="grid grid-cols-2 gap-2 rounded-lg border bg-muted/40 p-4 font-mono text-sm sm:grid-cols-4">
            {state.recoveryCodes.map((recoveryCode) => (
              <li key={recoveryCode} className="tabular">
                {recoveryCode}
              </li>
            ))}
          </ul>
          <div className="flex flex-wrap gap-2">
            <Button
              variant="outline"
              onClick={async () => {
                await navigator.clipboard.writeText(text);
                toast.success("Codes copiés dans le presse-papiers.");
              }}
            >
              <CopyIcon data-icon="inline-start" />
              Copier
            </Button>
            <Button
              variant="outline"
              onClick={() => {
                const url = URL.createObjectURL(new Blob([text], { type: "text/plain;charset=utf-8" }));
                const link = Object.assign(document.createElement("a"), {
                  href: url,
                  download: "codes-recuperation.txt",
                });
                link.click();
                URL.revokeObjectURL(url);
              }}
            >
              <DownloadIcon data-icon="inline-start" />
              Télécharger
            </Button>
          </div>
          <div className="flex items-center gap-2">
            <Checkbox
              id="saved"
              checked={state.acknowledged}
              onCheckedChange={(value) => dispatch({ type: "ACKNOWLEDGE", value: value === true })}
            />
            <Label htmlFor="saved">J&apos;ai enregistré mes codes de récupération</Label>
          </div>
        </CardContent>
        <CardFooter>
          <Button disabled={!state.acknowledged} onClick={() => dispatch({ type: "FINISH" })}>
            Terminer
          </Button>
        </CardFooter>
      </Card>
    );
  }

  if (user.two_factor.enabled) {
    return (
      <Alert>
        <ShieldCheckIcon />
        <AlertTitle>La double authentification est active</AlertTitle>
        <AlertDescription>Un code de votre application vous sera demandé à chaque connexion.</AlertDescription>
      </Alert>
    );
  }

  return (
    <div className="grid gap-6">
      {user.two_factor.required && (
        <Alert>
          <AlertCircleIcon />
          <AlertTitle>Activation obligatoire pour votre rôle</AlertTitle>
          <AlertDescription>
            Votre rôle donne accès à des fonctions sensibles. Activez la double authentification pour continuer.
          </AlertDescription>
        </Alert>
      )}

      {state.step === "intro" ? (
        <Card>
          <CardHeader>
            <CardTitle>Protégez votre compte</CardTitle>
            <CardDescription>
              En plus du mot de passe, un code à 6 chiffres généré par votre téléphone vous sera demandé à chaque
              connexion. Installez au préalable Google Authenticator, Microsoft Authenticator ou Authy.
            </CardDescription>
          </CardHeader>
          <CardFooter>
            <Button onClick={begin} disabled={state.starting}>
              {state.starting && <Spinner data-icon="inline-start" />}
              Commencer l&apos;activation
            </Button>
          </CardFooter>
        </Card>
      ) : (
        <Card>
          <CardHeader>
            <CardTitle>Scannez le QR code</CardTitle>
            <CardDescription>Dans votre application, ajoutez un compte puis scannez ce code.</CardDescription>
          </CardHeader>
          <CardContent className="grid items-start gap-8 md:grid-cols-[auto_1fr]">
            <div className="justify-self-center rounded-xl border bg-white p-3">
              {/* Image (et non HTML injecté) : un SVG affiché par <img> ne peut exécuter aucun script. */}
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img
                src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(state.setup.qr_svg)}`}
                alt="QR code d'activation de la double authentification"
                width={200}
                height={200}
              />
            </div>

            <div className="grid gap-6">
              <div className="grid gap-1.5">
                <span className="text-sm font-medium">Impossible de scanner ?</span>
                <span className="text-muted-foreground">Saisissez cette clé dans l&apos;application :</span>
                <code className="w-fit rounded-md bg-muted px-2 py-1 font-mono text-sm tracking-wider select-all">
                  {formatSecret(state.setup.secret)}
                </code>
              </div>

              <form
                className="grid gap-4"
                onSubmit={(event) => {
                  event.preventDefault();
                  void verify();
                }}
              >
                <Field data-invalid={state.error ? true : undefined}>
                  <FieldLabel htmlFor="confirm-code">Code affiché par l&apos;application</FieldLabel>
                  <InputOTP
                    id="confirm-code"
                    maxLength={TOTP_LENGTH}
                    pattern={REGEXP_ONLY_DIGITS}
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    value={state.code}
                    onChange={(code: string) => dispatch({ type: "CODE_CHANGED", code })}
                    onComplete={(code: string) => void verify(code)}
                    disabled={state.verifying}
                    aria-invalid={state.error ? true : undefined}
                  >
                    <InputOTPGroup>
                      <InputOTPSlot index={0} />
                      <InputOTPSlot index={1} />
                      <InputOTPSlot index={2} />
                    </InputOTPGroup>
                    <InputOTPSeparator />
                    <InputOTPGroup>
                      <InputOTPSlot index={3} />
                      <InputOTPSlot index={4} />
                      <InputOTPSlot index={5} />
                    </InputOTPGroup>
                  </InputOTP>
                  {state.error && <FieldError>{state.error}</FieldError>}
                </Field>

                <Button type="submit" className="w-fit" disabled={state.verifying || state.code.length !== TOTP_LENGTH}>
                  {state.verifying ? <Spinner data-icon="inline-start" /> : <CheckIcon data-icon="inline-start" />}
                  Activer
                </Button>
              </form>
            </div>
          </CardContent>
        </Card>
      )}
    </div>
  );
}
