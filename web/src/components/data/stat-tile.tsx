"use client";

import type { LucideIcon } from "lucide-react";
import Link from "next/link";

import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { cn } from "@/lib/utils";

/** Indicateur clé (hero number) : un nombre, son libellé, éventuellement un lien vers le détail. */
export function StatTile({
  label,
  value,
  hint,
  icon: Icon,
  tone = "default",
  href,
}: {
  label: string;
  value: string | number;
  hint?: string;
  icon?: LucideIcon;
  tone?: "default" | "danger";
  href?: string;
}) {
  const body = (
    <Card size="sm" className={cn("h-full transition-colors", href && "hover:bg-accent/50")}>
      <CardHeader>
        <CardDescription className="flex items-center gap-1.5">
          {Icon && <Icon className={cn("size-3.5", tone === "danger" && "text-destructive")} aria-hidden />}
          {label}
        </CardDescription>
        <CardTitle className={cn("text-3xl font-semibold tabular-nums", tone === "danger" && "text-destructive")}>
          {value}
        </CardTitle>
        {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
      </CardHeader>
    </Card>
  );

  return href ? (
    <Link href={href} className="rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-ring">
      {body}
    </Link>
  ) : (
    body
  );
}
