"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { AlertCircleIcon, EyeIcon, EyeOffIcon } from "lucide-react";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";

import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Spinner } from "@/components/ui/spinner";
import { useLogin } from "@/features/auth/api";
import { isApiError } from "@/lib/api/errors";
import { safeRedirect } from "@/lib/navigation/safe-redirect";

const schema = z.object({
  login: z.string().trim().min(1, "Saisissez votre e-mail ou votre identifiant.").max(254),
  password: z.string().min(1, "Saisissez votre mot de passe.").max(255),
});

type Values = z.infer<typeof schema>;

export function LoginForm() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const login = useLogin();
  const [formError, setFormError] = useState<string | null>(null);
  const [showPassword, setShowPassword] = useState(false);

  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { login: "", password: "" },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    const redirect = safeRedirect(searchParams.get("redirect"));

    try {
      const result = await login.mutateAsync(values);

      if (result.twoFactorRequired) {
        router.push(`/connexion/verification?redirect=${encodeURIComponent(redirect)}`);
        return;
      }

      router.replace(redirect);
    } catch (error) {
      form.resetField("password");

      if (!isApiError(error)) {
        setFormError("Une erreur inattendue est survenue. Réessayez.");
        return;
      }

      const fieldMessage = error.firstFieldError("login");

      if (error.status === 422 && fieldMessage) {
        form.setError("login", { message: fieldMessage }, { shouldFocus: true });
      } else if (error.status === 429) {
        setFormError(
          error.retryAfterSeconds
            ? `Trop de tentatives. Réessayez dans ${error.retryAfterSeconds} secondes.`
            : "Trop de tentatives. Réessayez dans quelques minutes.",
        );
      } else {
        setFormError(error.message);
      }
    }
  });

  const { errors, isSubmitting } = form.formState;
  const pending = isSubmitting || login.isPending;

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-6">
      {formError && (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{formError}</AlertDescription>
        </Alert>
      )}

      <FieldGroup>
        <Field data-invalid={errors.login ? true : undefined}>
          <FieldLabel htmlFor="login">Identifiant</FieldLabel>
          <Input
            id="login"
            autoComplete="username"
            autoCapitalize="none"
            spellCheck={false}
            placeholder="prenom.nom ou e-mail"
            aria-invalid={errors.login ? true : undefined}
            disabled={pending}
            autoFocus
            {...form.register("login")}
          />
          <FieldError errors={[errors.login]} />
        </Field>

        <Field data-invalid={errors.password ? true : undefined}>
          <FieldLabel htmlFor="password">Mot de passe</FieldLabel>
          <div className="relative">
            <Input
              id="password"
              type={showPassword ? "text" : "password"}
              autoComplete="current-password"
              className="pr-10"
              aria-invalid={errors.password ? true : undefined}
              disabled={pending}
              {...form.register("password")}
            />
            <Button
              type="button"
              variant="ghost"
              size="icon-sm"
              className="absolute top-1/2 right-1 -translate-y-1/2 text-muted-foreground"
              aria-label={showPassword ? "Masquer le mot de passe" : "Afficher le mot de passe"}
              aria-pressed={showPassword}
              onClick={() => setShowPassword((value) => !value)}
            >
              {showPassword ? <EyeOffIcon /> : <EyeIcon />}
            </Button>
          </div>
          <FieldError errors={[errors.password]} />
        </Field>
      </FieldGroup>

      <Button type="submit" size="lg" className="w-full" disabled={pending}>
        {pending && <Spinner data-icon="inline-start" />}
        Se connecter
      </Button>
    </form>
  );
}
