"use client";

import { useQuery } from "@tanstack/react-query";
import { FileSpreadsheetIcon, UsersIcon } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

import { useCustomerLanguages } from "@/components/brand/branding-context";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Field, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { ticketCategoriesQuery } from "@/features/tickets/api";
import { isApiError } from "@/lib/api/errors";
import { cn } from "@/lib/utils";

import { agentBasesQuery, useCustomerPreview, useImportContacts, useImportCustomers } from "../api";
import { type CustomerFilterForm, EMPTY_CUSTOMER_FILTERS, toAssignment, toCustomerFilters } from "../bases";
import { type AssignmentChoice, AssignmentPicker } from "./assignment-picker";

type Source = "file" | "customers";
const ANY = "__any__";

const SOURCES: { value: Source; label: string; icon: typeof UsersIcon }[] = [
  { value: "file", label: "Fichier CSV / Excel", icon: FileSpreadsheetIcon },
  { value: "customers", label: "Clients du CRM", icon: UsersIcon },
];

function CustomerFilters({
  value,
  onChange,
}: {
  value: CustomerFilterForm;
  onChange: (value: CustomerFilterForm) => void;
}) {
  const languages = useCustomerLanguages();
  const categories = useQuery(ticketCategoriesQuery);
  const set = (patch: Partial<CustomerFilterForm>) => onChange({ ...value, ...patch });

  return (
    <div className="grid gap-3 sm:grid-cols-2">
      <Field>
        <FieldLabel>Langue préférée</FieldLabel>
        <Select value={value.language || ANY} onValueChange={(code) => set({ language: code === ANY ? "" : code })}>
          <SelectTrigger aria-label="Langue préférée" className="w-full">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ANY}>Toutes les langues</SelectItem>
            {languages.map((language) => (
              <SelectItem key={language.code} value={language.code}>
                {language.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </Field>
      <Field>
        <FieldLabel>Plainte de catégorie</FieldLabel>
        <Select
          value={value.ticketCategory || ANY}
          onValueChange={(id) => set({ ticketCategory: id === ANY ? "" : id })}
        >
          <SelectTrigger aria-label="Plainte de catégorie" className="w-full">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ANY}>Toutes catégories</SelectItem>
            {categories.data?.flatMap((category) => [
              <SelectItem key={category.id} value={category.id}>
                {category.name}
              </SelectItem>,
              ...category.children.map((child) => (
                <SelectItem key={child.id} value={child.id} className="pl-6">
                  {child.name}
                </SelectItem>
              )),
            ])}
          </SelectContent>
        </Select>
      </Field>
      <Field>
        <FieldLabel htmlFor="ticket-from">Plainte déposée du</FieldLabel>
        <Input
          id="ticket-from"
          type="date"
          value={value.ticketFrom}
          onChange={(e) => set({ ticketFrom: e.target.value })}
        />
      </Field>
      <Field>
        <FieldLabel htmlFor="ticket-to">au</FieldLabel>
        <Input id="ticket-to" type="date" value={value.ticketTo} onChange={(e) => set({ ticketTo: e.target.value })} />
      </Field>
      <Field>
        <FieldLabel htmlFor="created-from">Client créé du</FieldLabel>
        <Input
          id="created-from"
          type="date"
          value={value.createdFrom}
          onChange={(e) => set({ createdFrom: e.target.value })}
        />
      </Field>
      <Field>
        <FieldLabel htmlFor="created-to">au</FieldLabel>
        <Input
          id="created-to"
          type="date"
          value={value.createdTo}
          onChange={(e) => set({ createdTo: e.target.value })}
        />
      </Field>
      <div className="flex items-center gap-2 sm:col-span-2">
        <Checkbox
          id="ticket-open"
          checked={value.ticketOpen}
          onCheckedChange={(checked) => set({ ticketOpen: checked === true })}
        />
        <Label htmlFor="ticket-open" className="font-normal">
          Seulement les clients qui ont une plainte encore ouverte
        </Label>
      </div>
    </div>
  );
}

/**
 * Ajout de numéros à une campagne (US-3.4, B3, B4) : fichier ou sélection de clients du CRM,
 * attribués dès l'ajout (un agent, répartition) ou laissés non attribués. Traitement en arrière-plan.
 */
export function ContactImportDialog({
  campaignId,
  open,
  onOpenChange,
  onStarted,
}: {
  campaignId: string;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onStarted: (importId: string) => void;
}) {
  const bases = useQuery({ ...agentBasesQuery(campaignId), enabled: open });
  const importFile = useImportContacts(campaignId);
  const importCustomers = useImportCustomers(campaignId);
  const preview = useCustomerPreview(campaignId);

  const [source, setSource] = useState<Source>("file");
  const [file, setFile] = useState<File | null>(null);
  const [filters, setFilters] = useState<CustomerFilterForm>(EMPTY_CUSTOMER_FILTERS);
  const [choice, setChoice] = useState<AssignmentChoice>({ mode: "none", agents: [] });
  const [error, setError] = useState<string | null>(null);

  const pending = importFile.isPending || importCustomers.isPending;
  const counted =
    preview.data &&
    preview.variables &&
    JSON.stringify(preview.variables) === JSON.stringify(toCustomerFilters(filters));

  const reset = () => {
    setFile(null);
    setFilters(EMPTY_CUSTOMER_FILTERS);
    setChoice({ mode: "none", agents: [] });
    setError(null);
    preview.reset();
  };

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const assignment = toAssignment(choice.mode, choice.agents);
    if ("error" in assignment) return setError(assignment.error);
    if (source === "file" && !file) return setError("Choisissez un fichier.");

    try {
      const created =
        source === "file" && file
          ? await importFile.mutateAsync({ file, assignment })
          : await importCustomers.mutateAsync({ filters: toCustomerFilters(filters), assignment });
      onStarted(created.id);
      toast.success("Ajout lancé : le rapport s'affiche dans la liste d'appels.");
      reset();
      onOpenChange(false);
    } catch (cause) {
      setError(
        isApiError(cause)
          ? (cause.firstFieldError("file") ?? cause.firstFieldError("agents") ?? cause.detail ?? cause.message)
          : "Ajout impossible.",
      );
    }
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (pending) return;
        if (!next) reset();
        onOpenChange(next);
      }}
    >
      <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>Ajouter des numéros</DialogTitle>
          <DialogDescription>
            Les numéros déjà présents dans la campagne sont ignorés. Un numéro non attribué n&apos;est appelé par
            personne.
          </DialogDescription>
        </DialogHeader>

        <form id="contact-import" onSubmit={submit} noValidate className="grid gap-5">
          <div role="tablist" aria-label="Source" className="grid grid-cols-2 gap-1 rounded-md bg-muted p-1">
            {SOURCES.map(({ value, label, icon: Icon }) => (
              <button
                key={value}
                type="button"
                role="tab"
                aria-selected={source === value}
                onClick={() => {
                  setSource(value);
                  setError(null);
                }}
                className={cn(
                  "flex items-center justify-center gap-2 rounded px-3 py-1.5 text-sm font-medium transition-colors",
                  "focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none",
                  source === value ? "bg-background shadow-sm" : "text-muted-foreground hover:text-foreground",
                )}
              >
                <Icon className="size-4" aria-hidden />
                {label}
              </button>
            ))}
          </div>

          {source === "file" ? (
            <Field>
              <FieldLabel htmlFor="import-file">Fichier</FieldLabel>
              <Input
                id="import-file"
                type="file"
                accept=".csv,.txt,.xlsx"
                onChange={(event) => {
                  setFile(event.target.files?.[0] ?? null);
                  setError(null);
                }}
              />
              <p className="text-xs text-muted-foreground">
                Colonnes reconnues : « Téléphone », « Nom », et « Agent » (identifiant ou e-mail) pour attribuer chaque
                ligne. La colonne « Agent » prime sur le choix ci-dessous.
              </p>
            </Field>
          ) : (
            <div className="grid gap-3">
              <CustomerFilters
                value={filters}
                onChange={(next) => {
                  setFilters(next);
                  setError(null);
                }}
              />
              <div className="flex flex-wrap items-center gap-3">
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  disabled={preview.isPending}
                  onClick={() => preview.mutate(toCustomerFilters(filters))}
                >
                  {preview.isPending && <Spinner data-icon="inline-start" />}
                  Compter les numéros
                </Button>
                {counted && preview.data && (
                  <p role="status" className="text-sm tabular-nums">
                    <span className="font-medium">{preview.data.count}</span> numéro{preview.data.count > 1 ? "s" : ""}{" "}
                    trouvé{preview.data.count > 1 ? "s" : ""}
                    {preview.data.already_in_campaign > 0 &&
                      `, dont ${preview.data.already_in_campaign} déjà dans la campagne`}
                  </p>
                )}
              </div>
            </div>
          )}

          {bases.isPending ? (
            <p className="flex items-center gap-2 text-sm text-muted-foreground">
              <Spinner className="size-4" /> Chargement des agents…
            </p>
          ) : (
            <AssignmentPicker
              agents={bases.data?.agents ?? []}
              value={choice}
              onChange={(next) => {
                setChoice(next);
                setError(null);
              }}
            />
          )}

          {error && (
            <Alert variant="destructive">
              <AlertDescription>{error}</AlertDescription>
            </Alert>
          )}
        </form>

        <DialogFooter>
          <Button variant="outline" disabled={pending} onClick={() => onOpenChange(false)}>
            Annuler
          </Button>
          <Button type="submit" form="contact-import" disabled={pending}>
            {pending && <Spinner data-icon="inline-start" />}
            {source === "file" ? "Importer" : "Ajouter les clients"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
