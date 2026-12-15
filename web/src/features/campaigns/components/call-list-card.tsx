"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { FileUpIcon, ListChecksIcon, PhoneIcon, PlusIcon, TriangleAlertIcon } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Field, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { isApiError } from "@/lib/api/errors";
import { cn } from "@/lib/utils";

import { campaignKeys, campaignProgressQuery, contactImportQuery, useAddContact } from "../api";
import { ContactImportDialog } from "./contact-import-dialog";

/** Statuts de contact (miroir de App\Domain\Campaign\ContactStatus), dans l'ordre de lecture. */
const STATUSES: { value: string; label: string; tone: string; fill: string; final: boolean }[] = [
  {
    value: "pending",
    label: "À appeler",
    tone: "bg-muted-foreground/30",
    fill: "fill-muted-foreground/30",
    final: false,
  },
  { value: "in_progress", label: "En cours", tone: "bg-primary/50", fill: "fill-primary/50", final: false },
  { value: "callback", label: "Rappels prévus", tone: "bg-warning", fill: "fill-warning", final: false },
  { value: "completed", label: "Aboutis", tone: "bg-success", fill: "fill-success", final: true },
  { value: "refused", label: "Refus", tone: "bg-destructive/70", fill: "fill-destructive/70", final: true },
  { value: "out_of_target", label: "Hors cible", tone: "bg-primary", fill: "fill-primary", final: true },
  {
    value: "exhausted",
    label: "Injoignables",
    tone: "bg-muted-foreground",
    fill: "fill-muted-foreground",
    final: true,
  },
  {
    value: "invalid",
    label: "Faux numéros",
    tone: "bg-muted-foreground/60",
    fill: "fill-muted-foreground/60",
    final: true,
  },
];

/**
 * Barre de répartition en SVG (attributs de présentation) : aucun attribut `style`, compatible
 * avec la CSP stricte. Le détail chiffré suit en texte (la couleur n'est pas seule porteuse de sens).
 */
function DistributionBar({ counts, total }: { counts: Record<string, number>; total: number }) {
  // Segments précalculés (position cumulée) : le rendu reste une fonction pure.
  const segments = STATUSES.reduce<{ key: string; x: number; width: number; fill: string }[]>((list, status) => {
    const count = counts[status.value] ?? 0;
    const previous = list.at(-1);
    return count === 0
      ? list
      : [
          ...list,
          { key: status.value, x: previous ? previous.x + previous.width : 0, width: count, fill: status.fill },
        ];
  }, []);

  return (
    <svg
      viewBox={`0 0 ${total} 1`}
      preserveAspectRatio="none"
      className="h-2.5 w-full overflow-hidden rounded-full"
      aria-hidden
    >
      <rect x={0} y={0} width={total} height={1} className="fill-muted" />
      {segments.map((segment) => (
        <rect key={segment.key} x={segment.x} y={0} width={segment.width} height={1} className={segment.fill} />
      ))}
    </svg>
  );
}

function ImportReport({ campaignId, importId }: { campaignId: string; importId: string }) {
  const queryClient = useQueryClient();
  const report = useQuery(contactImportQuery(campaignId, importId));
  const [notified, setNotified] = useState(false);
  const data = report.data;

  // Fin d'import : rafraîchir l'avancement une seule fois (état dérivé, sans effet).
  if (data && (data.status === "done" || data.status === "failed") && !notified) {
    setNotified(true);
    void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "progress"] });
    void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "bases"] });
  }

  const label = data?.source === "customers" ? "Clients du CRM" : `« ${data?.file_name ?? "la liste"} »`;

  if (!data || data.status === "pending" || data.status === "processing") {
    return (
      <p className="flex items-center gap-2 text-sm text-muted-foreground" role="status">
        <Spinner className="size-4" />
        Ajout de {label} en cours…
      </p>
    );
  }

  return (
    <div className="grid gap-2 rounded-md border bg-muted/40 p-3 text-sm" role="status">
      {data.status === "failed" ? (
        <p className="flex items-center gap-2 font-medium text-destructive">
          <TriangleAlertIcon className="size-4" aria-hidden />
          Import impossible : {data.errors[0]?.reason}
        </p>
      ) : (
        <p>
          <span className="font-medium">{label} :</span> {data.created_count} ajouté
          {data.created_count > 1 ? "s" : ""} · {data.duplicate_count} doublon{data.duplicate_count > 1 ? "s" : ""} ·{" "}
          {data.invalid_count} invalide{data.invalid_count > 1 ? "s" : ""} · {data.recognized_count} client
          {data.recognized_count > 1 ? "s" : ""} reconnu{data.recognized_count > 1 ? "s" : ""}
        </p>
      )}
      {data.status === "done" && (data.assigned.length > 0 || data.unassigned_count > 0) && (
        <p className="text-muted-foreground">
          Attribution : {data.assigned.map((row) => `${row.name} ${row.count}`).join(" · ")}
          {data.assigned.length > 0 && data.unassigned_count > 0 && " · "}
          {data.unassigned_count > 0 && (
            <span className="text-foreground">
              {data.unassigned_count} non attribué{data.unassigned_count > 1 ? "s" : ""}
            </span>
          )}
        </p>
      )}
      {data.status === "done" && data.errors.length > 0 && (
        <details>
          <summary className="cursor-pointer text-muted-foreground hover:text-foreground">
            Voir les lignes refusées ({data.errors.length}
            {data.invalid_count > data.errors.length ? ` sur ${data.invalid_count}` : ""})
          </summary>
          <ul className="mt-2 grid max-h-48 gap-1 overflow-y-auto text-xs">
            {data.errors.map((error) => (
              <li key={`${error.line}-${error.reason}`}>
                Ligne {error.line} : {error.reason}
              </li>
            ))}
          </ul>
        </details>
      )}
    </div>
  );
}

function AddContactDialog({
  campaignId,
  open,
  onOpenChange,
}: {
  campaignId: string;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const add = useAddContact(campaignId);
  const [phone, setPhone] = useState("");
  const [name, setName] = useState("");
  const [error, setError] = useState<string | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    try {
      await add.mutateAsync({ phone, name: name.trim() || null });
      toast.success("Numéro ajouté à la liste.");
      setPhone("");
      setName("");
      onOpenChange(false);
    } catch (cause) {
      setError(
        isApiError(cause) ? (cause.firstFieldError("phone") ?? cause.detail ?? cause.message) : "Ajout impossible.",
      );
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-sm">
        <DialogHeader>
          <DialogTitle>Ajouter un numéro</DialogTitle>
          <DialogDescription>Format libre (0815…, 815…, +243…) : il est normalisé automatiquement.</DialogDescription>
        </DialogHeader>
        <form id="add-contact" onSubmit={submit} noValidate>
          <FieldGroup>
            <Field data-invalid={error ? true : undefined}>
              <FieldLabel htmlFor="contact-phone">Téléphone</FieldLabel>
              <Input
                id="contact-phone"
                type="tel"
                inputMode="tel"
                autoComplete="off"
                value={phone}
                aria-invalid={error ? true : undefined}
                onChange={(event) => {
                  setPhone(event.target.value);
                  setError(null);
                }}
              />
              <FieldError>{error}</FieldError>
            </Field>
            <Field>
              <FieldLabel htmlFor="contact-name">Nom (facultatif)</FieldLabel>
              <Input id="contact-name" maxLength={120} value={name} onChange={(event) => setName(event.target.value)} />
            </Field>
          </FieldGroup>
        </form>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Annuler
          </Button>
          <Button type="submit" form="add-contact" disabled={add.isPending || phone.trim() === ""}>
            {add.isPending && <Spinner data-icon="inline-start" />}
            Ajouter
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/**
 * Liste d'appels d'une campagne (US-3.4) : import CSV / Excel (traité en arrière-plan, rapport
 * ligne par ligne), ajout manuel, avancement par statut.
 */
export function CallListCard({ campaignId, editable }: { campaignId: string; editable: boolean }) {
  const progress = useQuery(campaignProgressQuery(campaignId));
  const [importId, setImportId] = useState<string | null>(null);
  const [adding, setAdding] = useState(false);
  const [importing, setImporting] = useState(false);

  const data = progress.data;
  const total = data?.total ?? 0;
  const done = STATUSES.filter((s) => s.final).reduce((sum, s) => sum + (data?.by_status[s.value] ?? 0), 0);

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <ListChecksIcon className="size-4 text-muted-foreground" aria-hidden />
          Liste d&apos;appels
        </CardTitle>
        <CardDescription>
          {data
            ? `${done} traité${done > 1 ? "s" : ""} sur ${total} · ${data.calls_today} appel${data.calls_today > 1 ? "s" : ""} aujourd'hui`
            : "Chargement…"}
        </CardDescription>
        {editable && (
          <CardAction className="flex gap-2">
            <Button variant="outline" size="sm" onClick={() => setAdding(true)}>
              <PlusIcon data-icon="inline-start" />
              Numéro
            </Button>
            <Button size="sm" onClick={() => setImporting(true)}>
              <FileUpIcon data-icon="inline-start" />
              Importer
            </Button>
          </CardAction>
        )}
      </CardHeader>
      <CardContent className="grid gap-4">
        {importId && <ImportReport campaignId={campaignId} importId={importId} />}

        {progress.isPending ? (
          <Skeleton className="h-16 w-full" />
        ) : total === 0 ? (
          <div className="flex items-center gap-3 rounded-md border border-dashed p-4 text-sm text-muted-foreground">
            <PhoneIcon className="size-5 shrink-0" aria-hidden />
            <p>
              Aucun numéro pour l&apos;instant.{" "}
              {editable &&
                "Importez un fichier CSV ou Excel, ou ajoutez des clients du CRM, puis attribuez-les aux agents."}
            </p>
          </div>
        ) : (
          <>
            <DistributionBar counts={data?.by_status ?? {}} total={total} />
            <dl className="grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-4">
              {STATUSES.map((status) => (
                <div key={status.value} className="flex items-center gap-2">
                  <span className={cn("size-2 shrink-0 rounded-full", status.tone)} aria-hidden />
                  <dt className="flex-1 text-muted-foreground">{status.label}</dt>
                  <dd className="font-medium tabular-nums">{data?.by_status[status.value] ?? 0}</dd>
                </div>
              ))}
            </dl>
          </>
        )}
      </CardContent>

      {editable && <AddContactDialog campaignId={campaignId} open={adding} onOpenChange={setAdding} />}
      {editable && (
        <ContactImportDialog
          campaignId={campaignId}
          open={importing}
          onOpenChange={setImporting}
          onStarted={setImportId}
        />
      )}
    </Card>
  );
}
