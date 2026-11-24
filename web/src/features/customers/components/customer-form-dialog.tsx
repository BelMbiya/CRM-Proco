"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { PlusIcon, StarIcon, Trash2Icon } from "lucide-react";
import Link from "next/link";
import { useEffect, useState } from "react";
import { Controller, useFieldArray, useForm } from "react-hook-form";
import { toast } from "sonner";
import { z } from "zod";

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  Field,
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
  FieldSet,
  FieldLegend,
} from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { Textarea } from "@/components/ui/textarea";
import { useCustomerLanguages } from "@/components/brand/branding-context";
import { type ApiError, isApiError } from "@/lib/api/errors";

import { useCreateCustomer, useUpdateCustomer } from "../api";
import { type Customer, MAX_PHONES, looksLikePhone } from "../model";

const schema = z.object({
  name: z.string().trim().min(2, "Saisissez le nom du client.").max(160),
  email: z
    .string()
    .trim()
    .toLowerCase()
    .max(254)
    .refine((value) => value === "" || z.email().safeParse(value).success, "Adresse e-mail invalide."),
  notes: z.string().max(5000),
  /** Code ISO 639, « » = non renseignée (la liste est un paramètre : l'API revalide). */
  preferred_language: z.string().max(3),
  phones: z
    .array(z.object({ value: z.string().trim().refine(looksLikePhone, "Numéro de téléphone invalide.") }))
    .min(1, "Au moins un numéro est requis.")
    .max(MAX_PHONES),
});

type Values = z.infer<typeof schema>;

/** Valeur sentinelle du sélecteur (Radix interdit une valeur vide). */
const NO_LANGUAGE = "none";

/**
 * Création ou modification d'une fiche client. Le premier numéro est le principal (celui affiché
 * dans la file) ; l'API normalise tous les formats et refuse un numéro déjà attribué (409) :
 * on propose alors d'ouvrir la fiche existante plutôt que de créer un doublon.
 */
export function CustomerFormDialog({
  open,
  onOpenChange,
  customer,
  initialPhone = "",
  onSaved,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  customer?: Customer;
  initialPhone?: string;
  onSaved?: (customer: Customer) => void;
}) {
  const create = useCreateCustomer();
  const languages = useCustomerLanguages();
  const update = useUpdateCustomer(customer?.id ?? "");
  const [conflict, setConflict] = useState<string | null>(null);

  const defaults = (): Values => ({
    name: customer?.name ?? "",
    email: customer?.email ?? "",
    notes: customer?.notes ?? "",
    preferred_language: customer?.preferred_language ?? "",
    phones: customer?.phones?.length
      ? customer.phones.map((phone) => ({ value: phone.display }))
      : [{ value: initialPhone }],
  });

  const form = useForm<Values>({ resolver: zodResolver(schema), defaultValues: defaults() });
  const phones = useFieldArray({ control: form.control, name: "phones" });

  // Chaque ouverture repart de l'état courant de la fiche (ou du numéro saisi pendant l'appel).
  const { reset } = form;
  useEffect(() => {
    if (open) reset(defaults());
    // eslint-disable-next-line react-hooks/exhaustive-deps -- uniquement à l'ouverture
  }, [open, reset]);

  const mapErrors = (error: ApiError) => {
    if (error.is("customer-phone-taken")) {
      setConflict(error.extension("existing_customer_id"));
      return;
    }

    let mapped = false;
    for (const [field, messages] of Object.entries(error.fieldErrors)) {
      const path = field.startsWith("phones.") ? `${field}.value` : field;
      if (
        path === "phones" ||
        ["name", "email", "notes", "preferred_language"].includes(path) ||
        /^phones\.\d+\.value$/.test(path)
      ) {
        form.setError(path as keyof Values, { message: messages[0] }, { shouldFocus: !mapped });
        mapped = true;
      }
    }

    if (!mapped) toast.error(error.message);
  };

  const onSubmit = form.handleSubmit(async (values) => {
    setConflict(null);
    const payload = {
      name: values.name,
      email: values.email === "" ? null : values.email,
      notes: values.notes.trim() === "" ? null : values.notes,
      preferred_language: values.preferred_language === "" ? null : values.preferred_language,
      phones: values.phones.map((phone) => phone.value),
    };

    try {
      const saved = customer ? await update.mutateAsync(payload) : await create.mutateAsync(payload);
      toast.success(customer ? "Fiche client mise à jour." : `Fiche de ${saved.name} créée.`);
      onOpenChange(false);
      onSaved?.(saved);
    } catch (error) {
      if (isApiError(error)) mapErrors(error);
      else toast.error("Une erreur inattendue est survenue.");
    }
  });

  const { errors, isSubmitting } = form.formState;
  const formId = customer ? `customer-edit-${customer.id}` : "customer-create";

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (!next) setConflict(null);
        onOpenChange(next);
      }}
    >
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{customer ? "Modifier la fiche client" : "Nouvelle fiche client"}</DialogTitle>
          <DialogDescription>
            Le premier numéro est le numéro principal. Tous les formats sont acceptés (081…, +243…, 00243…).
          </DialogDescription>
        </DialogHeader>

        {conflict !== null && (
          <Alert variant="destructive">
            <AlertTitle>Ce numéro appartient déjà à un client</AlertTitle>
            <AlertDescription>
              Pour éviter un doublon, ouvrez la fiche existante.
              {conflict && (
                <Button asChild variant="link" className="h-auto p-0">
                  <Link href={`/clients/${conflict}`} onClick={() => onOpenChange(false)}>
                    Ouvrir la fiche existante
                  </Link>
                </Button>
              )}
            </AlertDescription>
          </Alert>
        )}

        <form id={formId} onSubmit={onSubmit} noValidate>
          <FieldGroup>
            <Field data-invalid={errors.name ? true : undefined}>
              <FieldLabel htmlFor={`${formId}-name`}>Nom complet</FieldLabel>
              <Input
                id={`${formId}-name`}
                autoComplete="off"
                aria-invalid={errors.name ? true : undefined}
                {...form.register("name")}
              />
              <FieldError errors={[errors.name]} />
            </Field>

            <FieldSet>
              <FieldLegend variant="label">Téléphones</FieldLegend>
              <div className="grid gap-2">
                {phones.fields.map((phone, index) => {
                  const error = errors.phones?.[index]?.value;

                  return (
                    <Field key={phone.id} data-invalid={error ? true : undefined}>
                      <div className="flex items-center gap-2">
                        <Input
                          aria-label={index === 0 ? "Numéro principal" : `Numéro ${index + 1}`}
                          inputMode="tel"
                          autoComplete="off"
                          placeholder="081 234 5678"
                          className="font-mono"
                          aria-invalid={error ? true : undefined}
                          {...form.register(`phones.${index}.value`)}
                        />
                        {index === 0 ? (
                          <span
                            className="flex size-9 shrink-0 items-center justify-center text-warning"
                            title="Numéro principal"
                          >
                            <StarIcon className="size-4 fill-current" aria-hidden />
                            <span className="sr-only">Numéro principal</span>
                          </span>
                        ) : (
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={`Retirer le numéro ${index + 1}`}
                            onClick={() => phones.remove(index)}
                          >
                            <Trash2Icon />
                          </Button>
                        )}
                      </div>
                      <FieldError errors={[error]} />
                    </Field>
                  );
                })}
              </div>
              <FieldError errors={[errors.phones?.root, errors.phones?.message ? errors.phones : undefined]} />
              {phones.fields.length < MAX_PHONES && (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="w-fit"
                  onClick={() => phones.append({ value: "" }, { shouldFocus: true })}
                >
                  <PlusIcon data-icon="inline-start" />
                  Ajouter un numéro
                </Button>
              )}
            </FieldSet>

            <Field data-invalid={errors.email ? true : undefined}>
              <FieldLabel htmlFor={`${formId}-email`}>Adresse e-mail</FieldLabel>
              <Input
                id={`${formId}-email`}
                type="email"
                autoComplete="off"
                aria-invalid={errors.email ? true : undefined}
                {...form.register("email")}
              />
              <FieldDescription>Facultative.</FieldDescription>
              <FieldError errors={[errors.email]} />
            </Field>

            <Field data-invalid={errors.preferred_language ? true : undefined}>
              <FieldLabel htmlFor={`${formId}-language`}>Langue préférée</FieldLabel>
              <Controller
                control={form.control}
                name="preferred_language"
                render={({ field }) => (
                  <Select
                    value={field.value || NO_LANGUAGE}
                    onValueChange={(value) => field.onChange(value === NO_LANGUAGE ? "" : value)}
                  >
                    <SelectTrigger
                      id={`${formId}-language`}
                      className="w-full sm:w-56"
                      aria-invalid={errors.preferred_language ? true : undefined}
                    >
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value={NO_LANGUAGE}>Non renseignée</SelectItem>
                      {languages.map((language) => (
                        <SelectItem key={language.code} value={language.code}>
                          {language.label}
                        </SelectItem>
                      ))}
                      {/* Langue retirée de la liste depuis : reste affichée, jamais effacée en silence. */}
                      {field.value && !languages.some((language) => language.code === field.value) && (
                        <SelectItem value={field.value}>{field.value}</SelectItem>
                      )}
                    </SelectContent>
                  </Select>
                )}
              />
              <FieldDescription>Enregistrée aussi pendant les appels de campagne.</FieldDescription>
              <FieldError errors={[errors.preferred_language]} />
            </Field>

            <Field data-invalid={errors.notes ? true : undefined}>
              <FieldLabel htmlFor={`${formId}-notes`}>Notes</FieldLabel>
              <Textarea
                id={`${formId}-notes`}
                rows={3}
                placeholder="Informations utiles au prochain appel (préférences, contexte…)"
                aria-invalid={errors.notes ? true : undefined}
                {...form.register("notes")}
              />
              <FieldError errors={[errors.notes]} />
            </Field>
          </FieldGroup>
        </form>

        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Annuler
          </Button>
          <Button type="submit" form={formId} disabled={isSubmitting}>
            {isSubmitting && <Spinner data-icon="inline-start" />}
            {customer ? "Enregistrer" : "Créer la fiche"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
