import type { Metadata } from "next";
import { Suspense } from "react";

import { LoginForm } from "@/features/auth/components/login-form";

export const metadata: Metadata = { title: "Connexion" };

export default function LoginPage() {
  return (
    <div className="grid gap-8">
      <header className="grid gap-1.5">
        <h2 className="text-2xl font-semibold tracking-tight">Connexion</h2>
        <p className="text-muted-foreground">Identifiez-vous pour accéder à votre espace.</p>
      </header>

      <Suspense>
        <LoginForm />
      </Suspense>

      <p className="text-center text-xs text-muted-foreground">
        Mot de passe oublié ? Contactez votre superviseur ou l&apos;administrateur.
      </p>
    </div>
  );
}
