"use client";

import { useInfiniteQuery } from "@tanstack/react-query";
import { HistoryIcon } from "lucide-react";
import Link from "next/link";

import { Button } from "@/components/ui/button";
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { type AuditTone, auditLabel } from "@/features/audit/labels";
import { cn } from "@/lib/utils";

import { userActivityQuery } from "../api";

const dateTime = new Intl.DateTimeFormat("fr-FR", { dateStyle: "medium", timeStyle: "short" });

const TONE_DOT: Record<AuditTone, string> = {
  neutral: "bg-muted-foreground/50",
  success: "bg-success",
  warning: "bg-warning",
  danger: "bg-destructive",
};

/**
 * Journal des actions d'un utilisateur, paginé par curseur (« Charger plus ») :
 * coût constant côté serveur, quel que soit l'historique.
 */
export function UserActivity({ userId }: { userId: string }) {
  const activity = useInfiniteQuery(userActivityQuery(userId));
  const entries = activity.data?.pages.flatMap((page) => page.data) ?? [];

  return (
    <Card>
      <CardHeader>
        <CardTitle>Activité</CardTitle>
        <CardDescription>Actions réalisées par ce collaborateur, des plus récentes aux plus anciennes.</CardDescription>
        <CardAction>
          <Button asChild variant="ghost" size="sm">
            <Link href={`/administration/audit?actor=${userId}`}>Voir dans le journal d&apos;audit</Link>
          </Button>
        </CardAction>
      </CardHeader>
      <CardContent>
        {activity.isPending ? (
          <div className="grid gap-3">
            {Array.from({ length: 4 }, (_, index) => (
              <Skeleton key={index} className="h-10 w-full" />
            ))}
          </div>
        ) : entries.length === 0 ? (
          <Empty>
            <EmptyHeader>
              <EmptyMedia variant="icon">
                <HistoryIcon />
              </EmptyMedia>
              <EmptyTitle>Aucune activité</EmptyTitle>
              <EmptyDescription>Ce collaborateur n&apos;a encore réalisé aucune action enregistrée.</EmptyDescription>
            </EmptyHeader>
          </Empty>
        ) : (
          <ol className="relative grid gap-0">
            {entries.map((entry) => {
              const { label, tone } = auditLabel(entry.action);

              return (
                <li
                  key={entry.id}
                  className="grid grid-cols-[auto_1fr_auto] items-baseline gap-3 border-b py-2.5 last:border-b-0"
                >
                  <span aria-hidden className={cn("size-2 translate-y-[-1px] rounded-full", TONE_DOT[tone])} />
                  <span className="grid">
                    <span className="font-medium">{label}</span>
                    {entry.ip_address && (
                      <span className="font-mono text-xs text-muted-foreground">{entry.ip_address}</span>
                    )}
                  </span>
                  <time className="text-muted-foreground" dateTime={entry.created_at}>
                    {dateTime.format(new Date(entry.created_at))}
                  </time>
                </li>
              );
            })}
          </ol>
        )}

        {activity.hasNextPage && (
          <Button
            variant="outline"
            className="mt-4 w-full"
            disabled={activity.isFetchingNextPage}
            onClick={() => void activity.fetchNextPage()}
          >
            {activity.isFetchingNextPage && <Spinner data-icon="inline-start" />}
            Charger plus
          </Button>
        )}
      </CardContent>
    </Card>
  );
}
