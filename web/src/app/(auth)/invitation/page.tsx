import type { Metadata } from "next";

import { AcceptInvitationForm } from "@/features/auth/components/accept-invitation-form";

export const metadata: Metadata = { title: "Activer mon compte" };

export default function InvitationPage() {
  return (
    <div className="grid gap-8">
      <header className="grid gap-1.5">
        <h2 className="text-2xl font-semibold tracking-tight">Activer mon compte</h2>
        <p className="text-muted-foreground">Choisissez votre mot de passe pour accéder au CRM.</p>
      </header>

      <AcceptInvitationForm />
    </div>
  );
}
