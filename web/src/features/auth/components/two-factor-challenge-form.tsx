"use client";

import { REGEXP_ONLY_DIGITS } from "input-otp";
import { AlertCircleIcon, KeyRoundIcon, SmartphoneIcon } from "lucide-react";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useReducer, useRef } from "react";

import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, FieldDescription, FieldError, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { InputOTP, InputOTPGroup, InputOTPSeparator, InputOTPSlot } from "@/components/ui/input-otp";
import { Spinner } from "@/components/ui/spinner";
import { useTwoFactorChallenge } from "@/features/auth/api";
import {
  type ChallengeEvent,
  canSubmit,
  initialChallengeState,
  submittedPayload,
  transition,
} from "@/features/auth/machines/two-factor-challenge-machine";
import { isApiError } from "@/lib/api/errors";
import { safeRedirect } from "@/lib/navigation/safe-redirect";

/** Traduit l'échec de l'API en événement de la machine. */
function failureEvent(error: unknown): ChallengeEvent {
  if (!isApiError(error)) return { type: "FAILED", formError: "Une erreur inattendue est survenue. Réessayez." };
  if (error.status === 401) return { type: "EXPIRED" };
  if (error.status === 422) {
    return {
      type: "REJECTED",
      fieldError: error.firstFieldError("code") ?? error.firstFieldError("recovery_code") ?? "Code invalide.",
    };
  }
  if (error.status === 429)
    return { type: "FAILED", formError: "Trop de tentatives. Patientez une minute avant de réessayer." };

  return { type: "FAILED", formError: error.message };
}

export function TwoFactorChallengeForm() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const challenge = useTwoFactorChallenge();
  const [state, dispatch] = useReducer(transition, initialChallengeState);
  // Verrou d'envoi : onComplete (OTP) et la soumission du formulaire peuvent survenir dans le même instant.
  const inflight = useRef(false);

  async function submit(completedInput?: string) {
    const base =
      completedInput === undefined ? state : transition(state, { type: "INPUT_CHANGED", value: completedInput });
    const payload = submittedPayload(transition(base, { type: "SUBMIT" }));

    if (!payload || inflight.current) return;

    inflight.current = true;
    if (completedInput !== undefined) dispatch({ type: "INPUT_CHANGED", value: completedInput });
    dispatch({ type: "SUBMIT" });

    try {
      await challenge.mutateAsync(payload);
      dispatch({ type: "SUCCEEDED" });
      router.replace(safeRedirect(searchParams.get("redirect")));
    } catch (error) {
      dispatch(failureEvent(error));
    } finally {
      inflight.current = false;
    }
  }

  if (state.status === "expired") {
    return (
      <div className="grid gap-4">
        <Alert>
          <AlertCircleIcon />
          <AlertDescription>
            Votre vérification a expiré (5 minutes). Pour votre sécurité, reconnectez-vous.
          </AlertDescription>
        </Alert>
        <Button asChild size="lg">
          <Link href="/connexion">Revenir à la connexion</Link>
        </Button>
      </div>
    );
  }

  const busy = state.status !== "entering";
  const method = state.status === "entering" || state.status === "submitting" ? state.method : "totp";
  const input = state.status === "entering" || state.status === "submitting" ? state.input : "";
  const fieldError = state.status === "entering" ? state.fieldError : null;
  const formError = state.status === "entering" ? state.formError : null;
  const onInput = (value: string) => dispatch({ type: "INPUT_CHANGED", value });

  return (
    <div className="grid gap-6">
      {formError && (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{formError}</AlertDescription>
        </Alert>
      )}

      <form
        className="grid gap-6"
        onSubmit={(event) => {
          event.preventDefault();
          void submit();
        }}
      >
        <Field data-invalid={fieldError ? true : undefined}>
          {method === "totp" ? (
            <>
              <FieldLabel htmlFor="totp">Code à 6 chiffres</FieldLabel>
              <InputOTP
                id="totp"
                maxLength={6}
                pattern={REGEXP_ONLY_DIGITS}
                inputMode="numeric"
                autoComplete="one-time-code"
                value={input}
                onChange={onInput}
                onComplete={(value: string) => void submit(value)}
                disabled={busy}
                autoFocus
                aria-invalid={fieldError ? true : undefined}
                containerClassName="gap-2"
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
              <FieldDescription>
                Ouvrez votre application d&apos;authentification (Google Authenticator, Authy…).
              </FieldDescription>
            </>
          ) : (
            <>
              <FieldLabel htmlFor="recovery">Code de récupération</FieldLabel>
              <Input
                id="recovery"
                autoComplete="off"
                autoCapitalize="none"
                spellCheck={false}
                placeholder="xxxxx-xxxxx"
                className="font-mono"
                value={input}
                onChange={(event) => onInput(event.target.value)}
                disabled={busy}
                autoFocus
                aria-invalid={fieldError ? true : undefined}
              />
              <FieldDescription>Chaque code de récupération ne fonctionne qu&apos;une seule fois.</FieldDescription>
            </>
          )}
          {fieldError && <FieldError>{fieldError}</FieldError>}
        </Field>

        <Button type="submit" size="lg" disabled={busy || !canSubmit(state)}>
          {state.status === "submitting" && <Spinner data-icon="inline-start" />}
          Vérifier
        </Button>
      </form>

      <Button
        type="button"
        variant="link"
        className="justify-self-center"
        disabled={busy}
        onClick={() => dispatch({ type: "SWITCH_METHOD" })}
      >
        {method === "totp" ? <KeyRoundIcon data-icon="inline-start" /> : <SmartphoneIcon data-icon="inline-start" />}
        {method === "totp" ? "Utiliser un code de récupération" : "Utiliser l'application d'authentification"}
      </Button>
    </div>
  );
}
