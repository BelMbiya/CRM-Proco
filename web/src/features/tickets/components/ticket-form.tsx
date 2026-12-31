"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQuery } from "@tanstack/react-query";
import { useEffect, useMemo, useState } from "react";
import { Controller, useForm, useWatch } from "react-hook-form";
import { toast } from "sonner";
import { z } from "zod";

import { Button } from "@/components/ui/button";
import {
  Field,
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
  FieldLegend,
  FieldSet,
} from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { Textarea } from "@/components/ui/textarea";
import { meQuery } from "@/features/auth/api";
import type { Customer } from "@/features/customers/model";
import { isApiError } from "@/lib/api/errors";
import { readDraft, useDraftWriter } from "@/lib/drafts";
import { cn } from "@/lib/utils";
import { randomUuid } from "@/lib/uuid";

import { teamsQuery, ticketCategoriesQuery, useCreateTicket } from "../api";
import { categoriesForTeam, needsSubcategory } from "../categories";
import { CHANNEL_LABELS, PRIORITY_LABELS, TICKET_CHANNELS, TICKET_PRIORITIES, type TicketDetail } from "../model";

import { TicketPriority } from "./ticket-badges";

const NONE = "none";

const schema = z.object({
  root: z.string().min(1, "Choisissez une catégorie."),
  sub: z.string(),
  channel: z.enum(TICKET_CHANNELS),
  priority: z.enum(TICKET_PRIORITIES),
  team: z.string(),
  subject: z.string().trim().min(3, "Résumez la plainte en quelques mots.").max(200),
  description: z.string().trim().min(3, "Décrivez la plainte.").max(20_000),
});

type Values = z.infer<typeof schema>;

/** Groupe de boutons radio compact (canal, priorité) : un clic, sans liste déroulante. */
function Segmented<T extends string>({
  name,
  value,
  options,
  onChange,
  render,
}: {
  name: string;
  value: T;
  options: readonly T[];
  onChange: (value: T) => void;
  render: (option: T) => React.ReactNode;
}) {
  return (
    <div role="radiogroup" aria-label={name} className="flex flex-wrap gap-1.5">
      {options.map((option) => (
        <button
          key={option}
          type="button"
          role="radio"
          aria-checked={value === option}
          onClick={() => onChange(option)}
          className={cn(
            "inline-flex h-9 items-center gap-2 rounded-md border px-3 text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
            value === option
              ? "border-primary bg-primary/8 font-medium text-foreground"
              : "bg-background text-muted-foreground hover:bg-accent hover:text-foreground",
          )}
        >
          {render(option)}
        </button>
      ))}
    </div>
  );
}

/**
 * Détail du ticket. La clé d'idempotence est tirée une fois par formulaire : un double clic ou
 * une relance après coupure réseau ne crée jamais deux tickets.
 */
/** Brouillon de la plainte en cours pour ce client : objet et description (texte libre seulement). */
const draftSchema = z.object({ subject: z.string().max(200), description: z.string().max(20_000) });

function restoreDraft(customerId: string): z.infer<typeof draftSchema> | null {
  const raw = readDraft(`ticket-new:${customerId}`);
  if (raw === null) return null;
  try {
    const parsed = draftSchema.safeParse(JSON.parse(raw));
    return parsed.success ? parsed.data : null;
  } catch {
    return null;
  }
}

export function TicketForm({
  customer,
  canRoute,
  onCreated,
}: {
  customer: Customer;
  canRoute: boolean;
  onCreated: (ticket: TicketDetail) => void;
}) {
  const [idempotencyKey] = useState(() => randomUuid());
  const create = useCreateTicket(idempotencyKey);
  const categories = useQuery(ticketCategoriesQuery);
  const { data: user } = useQuery(meQuery);
  const teams = useQuery({ ...teamsQuery, enabled: canRoute });
  const [restored] = useState(() => restoreDraft(customer.id));
  const draft = useDraftWriter(`ticket-new:${customer.id}`);

  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      root: "",
      sub: NONE,
      channel: "phone",
      priority: "normal",
      team: NONE,
      subject: restored?.subject ?? "",
      description: restored?.description ?? "",
    },
  });

  // Brouillon : chaque frappe dans l'objet ou la description est conservée localement.
  useEffect(() => {
    // `subscribe` (et non `watch`) : abonnement ciblé, sans rendu supplémentaire du formulaire.
    return form.subscribe({
      name: ["subject", "description"],
      formState: { values: true },
      callback: ({ values: { subject, description } }) => {
        draft.save(subject.trim() === "" && description.trim() === "" ? "" : JSON.stringify({ subject, description }));
      },
    });
  }, [form, draft]);

  const root = useWatch({ control: form.control, name: "root" });
  const team = useWatch({ control: form.control, name: "team" });
  // US-3.1 : un superviseur qui oriente voit les catégories de l'équipe choisie (la sienne par défaut).
  const targetTeam = canRoute ? (team !== NONE ? team : (user?.team?.id ?? null)) : null;
  const available = useMemo(() => categoriesForTeam(categories.data ?? [], targetTeam), [categories.data, targetTeam]);
  const selectedRoot = available.find((category) => category.id === root);
  const children = selectedRoot?.children ?? [];
  const subRequired = needsSubcategory(selectedRoot);

  const onSubmit = form.handleSubmit(async (values) => {
    if (subRequired && values.sub === NONE) {
      form.setError("sub", { message: "Choisissez une sous-catégorie." }, { shouldFocus: true });
      return;
    }

    try {
      const ticket = await create.mutateAsync({
        customer_id: customer.id,
        category_id: values.sub !== NONE ? values.sub : values.root,
        channel: values.channel,
        priority: values.priority,
        subject: values.subject,
        description: values.description,
        ...(canRoute && values.team !== NONE && { team_id: values.team }),
      });
      draft.discard();
      toast.success(`Ticket ${ticket.reference} créé.`);
      onCreated(ticket);
    } catch (error) {
      if (!isApiError(error)) {
        toast.error("Une erreur inattendue est survenue.");
        return;
      }

      const fields: Record<string, keyof Values> = {
        category_id: "root",
        team_id: "team",
        subject: "subject",
        description: "description",
        channel: "channel",
        priority: "priority",
      };
      let mapped = false;
      for (const [apiField, field] of Object.entries(fields)) {
        const message = error.firstFieldError(apiField);
        if (message) {
          form.setError(field, { message }, { shouldFocus: !mapped });
          mapped = true;
        }
      }
      if (!mapped) toast.error(error.message);
    }
  });

  const { errors, isSubmitting } = form.formState;

  return (
    <form onSubmit={onSubmit} noValidate className="grid gap-6">
      <FieldGroup>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field data-invalid={errors.root ? true : undefined}>
            <FieldLabel htmlFor="ticket-root">Catégorie</FieldLabel>
            <Controller
              control={form.control}
              name="root"
              render={({ field }) => (
                <Select
                  value={field.value}
                  onValueChange={(value) => {
                    field.onChange(value);
                    form.setValue("sub", NONE);
                  }}
                >
                  <SelectTrigger id="ticket-root" className="w-full" aria-invalid={errors.root ? true : undefined}>
                    <SelectValue placeholder={categories.isPending ? "Chargement…" : "Choisir"} />
                  </SelectTrigger>
                  <SelectContent>
                    {available.map((category) => (
                      <SelectItem key={category.id} value={category.id}>
                        {category.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            />
            <FieldError errors={[errors.root]} />
          </Field>

          <Field data-invalid={errors.sub ? true : undefined}>
            <FieldLabel htmlFor="ticket-sub">Sous-catégorie{subRequired && " (obligatoire)"}</FieldLabel>
            <Controller
              control={form.control}
              name="sub"
              render={({ field }) => (
                <Select
                  value={field.value}
                  onValueChange={(value) => {
                    field.onChange(value);
                    form.clearErrors("sub");
                  }}
                  disabled={children.length === 0}
                >
                  <SelectTrigger id="ticket-sub" className="w-full" aria-invalid={errors.sub ? true : undefined}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={NONE}>
                      {children.length === 0 ? "Aucune" : subRequired ? "Choisir" : "Non précisée"}
                    </SelectItem>
                    {children.map((child) => (
                      <SelectItem key={child.id} value={child.id}>
                        {child.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            />
            <FieldError errors={[errors.sub]} />
          </Field>
        </div>

        <FieldSet>
          <FieldLegend variant="label">Canal</FieldLegend>
          <Controller
            control={form.control}
            name="channel"
            render={({ field }) => (
              <Segmented
                name="Canal"
                value={field.value}
                options={TICKET_CHANNELS}
                onChange={field.onChange}
                render={(channel) => CHANNEL_LABELS[channel]}
              />
            )}
          />
        </FieldSet>

        <FieldSet>
          <FieldLegend variant="label">Priorité</FieldLegend>
          <Controller
            control={form.control}
            name="priority"
            render={({ field }) => (
              <Segmented
                name="Priorité"
                value={field.value}
                options={TICKET_PRIORITIES}
                onChange={field.onChange}
                render={(priority) => (
                  <>
                    <TicketPriority priority={priority} />
                    {PRIORITY_LABELS[priority]}
                  </>
                )}
              />
            )}
          />
        </FieldSet>

        {canRoute && (
          <Field data-invalid={errors.team ? true : undefined}>
            <FieldLabel htmlFor="ticket-team">Équipe</FieldLabel>
            <Controller
              control={form.control}
              name="team"
              render={({ field }) => (
                <Select
                  value={field.value}
                  onValueChange={(value) => {
                    field.onChange(value);
                    // Catégorie non proposée à la nouvelle équipe : on la retire plutôt que d'échouer à l'envoi.
                    const next = categoriesForTeam(
                      categories.data ?? [],
                      value !== NONE ? value : (user?.team?.id ?? null),
                    );
                    const keptRoot = next.find((category) => category.id === form.getValues("root"));
                    if (!keptRoot) form.setValue("root", "");
                    if (!keptRoot?.children.some((c) => c.id === form.getValues("sub"))) form.setValue("sub", NONE);
                  }}
                >
                  <SelectTrigger id="ticket-team" className="w-full sm:w-72">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={NONE}>Ma propre équipe</SelectItem>
                    {teams.data?.map((team) => (
                      <SelectItem key={team.id} value={team.id}>
                        {team.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            />
            <FieldDescription>Orienter le ticket directement vers l&apos;équipe qui le traitera.</FieldDescription>
            <FieldError errors={[errors.team]} />
          </Field>
        )}

        <Field data-invalid={errors.subject ? true : undefined}>
          <FieldLabel htmlFor="ticket-subject">Objet</FieldLabel>
          <Input
            id="ticket-subject"
            autoComplete="off"
            maxLength={200}
            placeholder="Ex. : facture de novembre prélevée deux fois"
            aria-invalid={errors.subject ? true : undefined}
            {...form.register("subject")}
          />
          <FieldError errors={[errors.subject]} />
        </Field>

        <Field data-invalid={errors.description ? true : undefined}>
          <FieldLabel htmlFor="ticket-description">Description</FieldLabel>
          <Textarea
            id="ticket-description"
            rows={6}
            placeholder="Ce que dit le client, ce qui a déjà été tenté, les références utiles…"
            aria-invalid={errors.description ? true : undefined}
            {...form.register("description")}
          />
          <FieldError errors={[errors.description]} />
        </Field>
      </FieldGroup>

      <div className="flex justify-end">
        <Button type="submit" size="lg" disabled={isSubmitting}>
          {isSubmitting && <Spinner data-icon="inline-start" />}
          Créer le ticket
        </Button>
      </div>
    </form>
  );
}
