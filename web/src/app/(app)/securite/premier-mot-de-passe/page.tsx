import type { Metadata } from "next";

import { InitialPasswordForm } from "@/features/auth/components/initial-password-form";

export const metadata: Metadata = { title: "Choisir mon mot de passe" };

export default function InitialPasswordPage() {
  return (
    <div className="mx-auto grid max-w-md gap-6">
      <header className="grid gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">Choisir mon mot de passe</h1>
        <p className="text-muted-foreground">
          Vous vous êtes connecté avec un mot de passe temporaire. Remplacez-le par un mot de passe que vous seul
          connaissez pour accéder au CRM.
        </p>
      </header>
      <InitialPasswordForm />
    </div>
  );
}
