import type { Metadata } from "next";
import { Suspense } from "react";

import { TwoFactorChallengeForm } from "@/features/auth/components/two-factor-challenge-form";

export const metadata: Metadata = { title: "Vérification en deux étapes" };

export default function TwoFactorChallengePage() {
  return (
    <div className="grid gap-8">
      <header className="grid gap-1.5">
        <h2 className="text-2xl font-semibold tracking-tight">Vérification en deux étapes</h2>
        <p className="text-muted-foreground">Confirmez votre identité pour terminer la connexion.</p>
      </header>

      <Suspense>
        <TwoFactorChallengeForm />
      </Suspense>
    </div>
  );
}
