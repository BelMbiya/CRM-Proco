"use client";

import { ArrowRightIcon } from "lucide-react";

import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";

import type { AuditEntry } from "../api";
import { auditLabel } from "../labels";
import { changeRows, formatValue } from "../model";

const dateTime = new Intl.DateTimeFormat("fr-FR", { dateStyle: "full", timeStyle: "medium" });

function Detail({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="grid grid-cols-[9rem_1fr] gap-3 py-1.5">
      <dt className="text-muted-foreground">{label}</dt>
      <dd className="min-w-0 break-words">{children}</dd>
    </div>
  );
}

/** Détail d'une entrée : contexte (qui, quand, d'où) et modifications champ par champ. */
export function AuditEntryDialog({ entry, onClose }: { entry: AuditEntry | null; onClose: () => void }) {
  const rows = entry ? changeRows(entry.changes) : [];
  const metadata = entry?.metadata ? Object.entries(entry.metadata) : [];

  return (
    <Dialog open={entry !== null} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="sm:max-w-2xl">
        {entry && (
          <>
            <DialogHeader>
              <DialogTitle>{auditLabel(entry.action).label}</DialogTitle>
              <DialogDescription className="font-mono text-xs">{entry.action}</DialogDescription>
            </DialogHeader>

            <dl className="divide-y text-sm">
              <Detail label="Date">
                <time dateTime={entry.created_at}>{dateTime.format(new Date(entry.created_at))}</time>
              </Detail>
              <Detail label="Acteur">
                {entry.actor ? `${entry.actor.name} (@${entry.actor.username})` : "Aucun (non connecté ou système)"}
              </Detail>
              {entry.target && (
                <Detail label="Cible">
                  <span className="font-mono text-xs">
                    {entry.target.type} · {entry.target.id}
                  </span>
                </Detail>
              )}
              <Detail label="Adresse IP">
                <span className="font-mono text-xs">{entry.ip_address ?? "—"}</span>
              </Detail>
              <Detail label="Navigateur">
                <span className="text-xs text-muted-foreground">{entry.user_agent ?? "—"}</span>
              </Detail>
              {metadata.map(([key, value]) => (
                <Detail key={key} label={key}>
                  {formatValue(value)}
                </Detail>
              ))}
            </dl>

            {rows.length > 0 && (
              <div className="overflow-hidden rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow className="hover:bg-transparent">
                      <TableHead>Champ</TableHead>
                      <TableHead>Avant</TableHead>
                      <TableHead className="w-6" />
                      <TableHead>Après</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {rows.map((row) => (
                      <TableRow key={row.field}>
                        <TableCell className="font-mono text-xs">{row.field}</TableCell>
                        <TableCell className="text-muted-foreground line-through decoration-destructive/50">
                          {formatValue(row.before)}
                        </TableCell>
                        <TableCell>
                          <ArrowRightIcon className="size-3.5 text-muted-foreground" aria-label="devient" />
                        </TableCell>
                        <TableCell className="font-medium">{formatValue(row.after)}</TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            )}
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}
