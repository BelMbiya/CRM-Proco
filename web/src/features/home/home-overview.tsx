"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowRightIcon, CommandIcon, ShieldAlertIcon, ShieldCheckIcon } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect } from "react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Kbd } from "@/components/ui/kbd";
import { meQuery } from "@/features/auth/api";
import { roleLabel } from "@/lib/auth/permissions";
import { landingPath } from "@/lib/navigation/navigation";

const dateFormatter = new Intl.DateTimeFormat("fr-FR", { dateStyle: "long", timeStyle: "short" });

function greeting(date: Date): string {
  const hour = date.getHours();
  return hour < 5 || hour >= 18 ? "Bonsoir" : "Bonjour";
}

export function HomeOverview() {
  const router = useRouter();
  const { data: user } = useQuery(meQuery);
  const landing = landingPath(user);

  // Agent de première ligne : l'accueil cède la place à son écran de travail (sans entrée d'historique).
  useEffect(() => {
    if (user && landing !== "/") router.replace(landing);
  }, [user, landing, router]);

  if (!user || landing !== "/") return null;

  const firstName = user.name.split(" ")[0] ?? user.name;

  return (
    <div className="mx-auto grid max-w-5xl gap-8">
      <header className="grid gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">
          {greeting(new Date())}, {firstName}
        </h1>
        <p className="text-muted-foreground">
          Le traitement des tickets et des fiches clients arrive avec la prochaine étape du projet.
        </p>
      </header>

      <div className="grid gap-4 md:grid-cols-3">
        <Card>
          <CardHeader>
            <CardDescription>Votre rôle</CardDescription>
            <CardTitle className="text-lg">{roleLabel(user)}</CardTitle>
          </CardHeader>
          <CardContent className="text-muted-foreground">
            <span className="font-mono text-xs">@{user.username}</span>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardDescription>Double authentification</CardDescription>
            <CardTitle className="flex items-center gap-2 text-lg">
              {user.two_factor.enabled ? (
                <>
                  <ShieldCheckIcon className="size-5 text-success" aria-hidden />
                  Active
                </>
              ) : (
                <>
                  <ShieldAlertIcon className="size-5 text-warning" aria-hidden />
                  Inactive
                </>
              )}
            </CardTitle>
          </CardHeader>
          <CardContent>
            {user.two_factor.enabled ? (
              <Badge variant="secondary">Compte protégé</Badge>
            ) : (
              <Button asChild variant="link" className="h-auto p-0">
                <Link href="/securite/double-authentification">
                  Activer maintenant
                  <ArrowRightIcon data-icon="inline-end" />
                </Link>
              </Button>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardDescription>Connecté depuis</CardDescription>
            <CardTitle className="text-lg">
              {user.last_login_at ? (
                <time dateTime={user.last_login_at}>{dateFormatter.format(new Date(user.last_login_at))}</time>
              ) : (
                "—"
              )}
            </CardTitle>
          </CardHeader>
          <CardContent className="text-muted-foreground">Pensez à vous déconnecter sur un poste partagé.</CardContent>
        </Card>
      </div>

      <Card className="bg-muted/40">
        <CardContent className="flex flex-wrap items-center gap-3 text-muted-foreground">
          <CommandIcon className="size-4" aria-hidden />
          Astuce : appuyez sur <Kbd>Ctrl K</Kbd> pour ouvrir une page ou lancer une action sans quitter le clavier.
        </CardContent>
      </Card>
    </div>
  );
}
