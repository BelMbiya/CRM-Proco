import type { Branding } from "@/lib/branding";
import { cn } from "@/lib/utils";

/**
 * Logo de l'instance, ou monogramme généré depuis le nom de l'entreprise.
 *
 * Deux logos : celui du thème clair, et celui du thème sombre (texte clair). Le bon s'affiche par
 * CSS selon le thème, sans script ni flash ; `surface="dark"` force la version sombre (panneau de
 * marque coloré). Le nom n'est écrit à côté que sans logo : un logo le contient déjà.
 * Les logos sont affichés par <img> : un SVG ne peut y exécuter aucun script.
 */
export function BrandMark({
  branding,
  surface = "theme",
  size = "md",
  compact = false,
}: {
  branding: Branding;
  /** `theme` : suit le thème ; `dark` : fond sombre ou coloré quel que soit le thème. */
  surface?: "theme" | "dark";
  size?: "md" | "lg";
  compact?: boolean;
}) {
  const initials = branding.companyName
    .split(/[\s&]+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((word) => word[0]?.toUpperCase())
    .join("");
  const dark = branding.logoDarkUrl ?? branding.logoUrl;
  const image = cn("w-auto max-w-full object-contain", size === "lg" ? "h-24" : "h-11");

  if (branding.logoUrl) {
    return (
      <span className="flex min-w-0 items-center">
        {surface === "dark" ? (
          // eslint-disable-next-line @next/next/no-img-element -- logo servi par l'API, taille déjà maîtrisée
          <img src={dark ?? branding.logoUrl} alt={branding.companyName} className={image} />
        ) : (
          <>
            {/* eslint-disable-next-line @next/next/no-img-element -- logo servi par l'API */}
            <img src={branding.logoUrl} alt={branding.companyName} className={cn(image, "dark:hidden")} />
            {/* eslint-disable-next-line @next/next/no-img-element -- logo servi par l'API */}
            <img src={dark ?? branding.logoUrl} alt={branding.companyName} className={cn(image, "hidden dark:block")} />
          </>
        )}
      </span>
    );
  }

  return (
    <div className="relative flex items-center gap-3">
      <span
        aria-hidden
        className={cn(
          "flex size-8 items-center justify-center rounded-md text-xs font-semibold",
          surface === "dark"
            ? "bg-primary-foreground/15 text-primary-foreground ring-1 ring-primary-foreground/25"
            : "bg-primary glow text-primary-foreground",
        )}
      >
        {initials || "CR"}
      </span>
      {!compact && <span className="text-sm font-semibold tracking-tight">{branding.companyName}</span>}
    </div>
  );
}
