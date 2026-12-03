import type { Metadata } from "next";

import { TwoFactorEnrollment } from "@/features/auth/components/two-factor-enrollment";

export const metadata: Metadata = { title: "Double authentification" };

export default function TwoFactorPage() {
  return (
    <div className="mx-auto grid max-w-3xl gap-6">
      <header className="grid gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">Double authentification</h1>
        <p className="text-muted-foreground">
          Un second facteur protège votre compte même si votre mot de passe fuite.
        </p>
      </header>
      <TwoFactorEnrollment />
    </div>
  );
}
