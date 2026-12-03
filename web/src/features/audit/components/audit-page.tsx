"use client";

import { useInfiniteQuery } from "@tanstack/react-query";
import { AlertCircleIcon, ScrollTextIcon, XIcon } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useMemo, useState } from "react";

import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectSeparator,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { cn } from "@/lib/utils";

import { type AuditEntry, auditLogsQuery } from "../api";
import { type AuditTone, KNOWN_AUDIT_ACTIONS, auditLabel } from "../labels";
import { AUDIT_DOMAINS, type AuditFilters, parseAuditFilters, toAuditSearchParams } from "../model";

import { AuditEntryDialog } from "./audit-entry-dialog";

const ALL = "all";
const dateTime = new Intl.DateTimeFormat("fr-FR", { dateStyle: "short", timeStyle: "medium" });

const TONE: Record<AuditTone, string> = {
  neutral: "bg-muted text-foreground",
  success: "bg-success/12 text-success",
  warning: "bg-warning/15 text-warning-foreground dark:text-warning",
  danger: "bg-destructive/12 text-destructive",
};

function useAuditFilters(): [AuditFilters, (patch: Partial<AuditFilters>) => void] {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const filters = useMemo(() => parseAuditFilters(new URLSearchParams(searchParams.toString())), [searchParams]);

  const update = useCallback(
    (patch: Partial<AuditFilters>) => {
      const query = toAuditSearchParams({ ...filters, ...patch }).toString();
      router.replace(query ? `${pathname}?${query}` : pathname, { scroll: false });
    },
    [filters, pathname, router],
  );

  return [filters, update];
}

export function AuditPage() {
  const [filters, setFilters] = useAuditFilters();
  const logs = useInfiniteQuery(auditLogsQuery(filters));
  const [selected, setSelected] = useState<AuditEntry | null>(null);

  const entries = logs.data?.pages.flatMap((page) => page.data) ?? [];
  const filtered = Object.values(filters).some((value) => value !== null);

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      <PageHeader
        title="Journal d'audit"
        description="Opérations sensibles : connexions, droits, comptes, paramètres. Inaltérable."
      />

      <div className="flex flex-wrap items-end gap-3">
        <div className="grid gap-1.5">
          <Label htmlFor="audit-action">Action</Label>
          <Select
            value={filters.action ?? ALL}
            onValueChange={(value) => setFilters({ action: value === ALL ? null : value })}
          >
            <SelectTrigger id="audit-action" className="w-64">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Toutes les actions</SelectItem>
              <SelectSeparator />
              <SelectGroup>
                <SelectLabel>Domaines</SelectLabel>
                {AUDIT_DOMAINS.map((domain) => (
                  <SelectItem key={domain.value} value={domain.value}>
                    {domain.label}
                  </SelectItem>
                ))}
              </SelectGroup>
              <SelectSeparator />
              <SelectGroup>
                <SelectLabel>Actions</SelectLabel>
                {KNOWN_AUDIT_ACTIONS.map((action) => (
                  <SelectItem key={action} value={action}>
                    {auditLabel(action).label}
                  </SelectItem>
                ))}
              </SelectGroup>
            </SelectContent>
          </Select>
        </div>

        <div className="grid gap-1.5">
          <Label htmlFor="audit-from">Du</Label>
          <Input
            id="audit-from"
            type="date"
            className="w-40"
            value={filters.from ?? ""}
            max={filters.to ?? undefined}
            onChange={(event) => setFilters({ from: event.target.value || null })}
          />
        </div>
        <div className="grid gap-1.5">
          <Label htmlFor="audit-to">Au</Label>
          <Input
            id="audit-to"
            type="date"
            className="w-40"
            value={filters.to ?? ""}
            min={filters.from ?? undefined}
            onChange={(event) => setFilters({ to: event.target.value || null })}
          />
        </div>

        {filters.actor && (
          <Badge variant="secondary" className="h-8 gap-1.5 px-2.5">
            Acteur filtré
            <button
              type="button"
              aria-label="Retirer le filtre d'acteur"
              className="rounded-sm opacity-70 hover:opacity-100"
              onClick={() => setFilters({ actor: null })}
            >
              <XIcon className="size-3.5" />
            </button>
          </Badge>
        )}

        {filtered && (
          <Button variant="ghost" onClick={() => setFilters({ action: null, actor: null, from: null, to: null })}>
            <XIcon data-icon="inline-start" />
            Réinitialiser
          </Button>
        )}
      </div>

      {logs.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{logs.error.message}</AlertDescription>
        </Alert>
      ) : !logs.isPending && entries.length === 0 ? (
        <Empty className="border">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <ScrollTextIcon />
            </EmptyMedia>
            <EmptyTitle>Aucune entrée</EmptyTitle>
            <EmptyDescription>Aucune opération ne correspond à ces critères.</EmptyDescription>
          </EmptyHeader>
        </Empty>
      ) : (
        <div className="overflow-hidden rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead className="w-44">Date</TableHead>
                <TableHead>Action</TableHead>
                <TableHead>Acteur</TableHead>
                <TableHead>Adresse IP</TableHead>
                <TableHead className="w-24 text-right">
                  <span className="sr-only">Détail</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {logs.isPending
                ? Array.from({ length: 8 }, (_, index) => (
                    <TableRow key={index}>
                      <TableCell colSpan={5}>
                        <Skeleton className="h-6 w-full" />
                      </TableCell>
                    </TableRow>
                  ))
                : entries.map((entry) => {
                    const { label, tone } = auditLabel(entry.action);

                    return (
                      <TableRow key={entry.id}>
                        <TableCell className="text-muted-foreground">
                          <time dateTime={entry.created_at}>{dateTime.format(new Date(entry.created_at))}</time>
                        </TableCell>
                        <TableCell>
                          <Badge variant="secondary" className={cn("font-medium", TONE[tone])}>
                            {label}
                          </Badge>
                        </TableCell>
                        <TableCell>
                          {entry.actor ? (
                            <Link href={`/administration/utilisateurs/${entry.actor.id}`} className="hover:underline">
                              {entry.actor.name}
                            </Link>
                          ) : (
                            <span className="text-muted-foreground">—</span>
                          )}
                        </TableCell>
                        <TableCell className="font-mono text-xs text-muted-foreground">
                          {entry.ip_address ?? "—"}
                        </TableCell>
                        <TableCell className="text-right">
                          <Button variant="ghost" size="sm" onClick={() => setSelected(entry)}>
                            Détail
                          </Button>
                        </TableCell>
                      </TableRow>
                    );
                  })}
            </TableBody>
          </Table>
        </div>
      )}

      {logs.hasNextPage && (
        <Button
          variant="outline"
          className="justify-self-center"
          disabled={logs.isFetchingNextPage}
          onClick={() => void logs.fetchNextPage()}
        >
          {logs.isFetchingNextPage && <Spinner data-icon="inline-start" />}
          Charger plus
        </Button>
      )}

      <AuditEntryDialog entry={selected} onClose={() => setSelected(null)} />
    </div>
  );
}
