import { CheckIcon, CircleIcon } from "lucide-react";

import { cn } from "@/lib/utils";

import type { PasswordCheck } from "../password";

/** Règles du mot de passe cochées en direct (annoncées aux lecteurs d'écran). */
export function PasswordChecklist({ checks }: { checks: PasswordCheck[] }) {
  return (
    <ul className="grid gap-1.5 text-sm" aria-live="polite" aria-label="Règles du mot de passe">
      {checks.map((check) => (
        <li
          key={check.id}
          className={cn("flex items-center gap-2", check.ok ? "text-success" : "text-muted-foreground")}
        >
          {check.ok ? <CheckIcon className="size-4" aria-hidden /> : <CircleIcon className="size-3.5" aria-hidden />}
          <span>
            {check.label}
            <span className="sr-only">{check.ok ? " : respectée" : " : non respectée"}</span>
          </span>
        </li>
      ))}
    </ul>
  );
}
