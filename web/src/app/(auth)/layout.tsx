import { HeadsetIcon, ShieldCheckIcon, TimerIcon } from "lucide-react";

import { BrandMark } from "@/components/brand/brand-mark";
import { getBranding } from "@/lib/branding";

const HIGHLIGHTS = [
  { icon: HeadsetIcon, text: "Chaque appel suivi de bout en bout, sans perte d'historique." },
  { icon: TimerIcon, text: "Délais de traitement visibles en temps réel." },
  { icon: ShieldCheckIcon, text: "Accès protégés par double authentification." },
];

export default async function AuthLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  const branding = await getBranding();

  return (
    <div className="grid min-h-svh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
      <aside className="auth-panel relative hidden overflow-hidden text-primary-foreground lg:flex lg:flex-col lg:justify-between lg:p-12">
        <BrandMark branding={branding} inverted />

        <div className="relative max-w-md space-y-8">
          <h1 className="text-3xl leading-tight font-semibold tracking-tight text-balance">
            Le centre de relation client de {branding.companyName}.
          </h1>
          <ul className="space-y-4">
            {HIGHLIGHTS.map(({ icon: Icon, text }) => (
              <li key={text} className="flex items-start gap-3 text-sm/6 text-primary-foreground/85">
                <Icon className="mt-0.5 size-4 shrink-0" aria-hidden />
                {text}
              </li>
            ))}
          </ul>
        </div>

        <p className="relative text-xs text-primary-foreground/70">
          Accès réservé au personnel autorisé. Toute connexion est journalisée.
        </p>
      </aside>

      <main className="flex items-center justify-center px-6 py-12 sm:px-10">
        <div className="w-full max-w-sm">
          <div className="mb-10 lg:hidden">
            <BrandMark branding={branding} />
          </div>
          {children}
        </div>
      </main>
    </div>
  );
}
