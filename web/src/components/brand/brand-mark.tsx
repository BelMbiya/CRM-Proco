import type { Branding } from "@/lib/branding";
import { cn } from "@/lib/utils";

/**
 * Logo de l'instance, ou monogramme généré depuis le nom de l'entreprise.
 * Le logo est affiché par <img> : un SVG ne peut y exécuter aucun script.
 */
export function BrandMark({
  branding,
  inverted = false,
  compact = false,
}: {
  branding: Branding;
  inverted?: boolean;
  compact?: boolean;
}) {
  const initials = branding.companyName
    .split(/[\s&]+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((word) => word[0]?.toUpperCase())
    .join("");

  return (
    <div className="relative flex items-center gap-3">
      {branding.logoUrl ? (
        // eslint-disable-next-line @next/next/no-img-element -- logo servi par l'API, taille déjà maîtrisée
        <img src={branding.logoUrl} alt="" className="h-8 w-auto max-w-32 object-contain" />
      ) : (
        <span
          aria-hidden
          className={cn(
            "flex size-8 items-center justify-center rounded-md text-xs font-semibold",
            inverted
              ? "bg-primary-foreground/15 text-primary-foreground ring-1 ring-primary-foreground/25"
              : "bg-primary text-primary-foreground",
          )}
        >
          {initials || "CR"}
        </span>
      )}
      {!compact && <span className="text-sm font-semibold tracking-tight">{branding.companyName}</span>}
    </div>
  );
}
