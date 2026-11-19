"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { Controller, useForm } from "react-hook-form";
import { toast } from "sonner";
import { z } from "zod";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card";
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { isApiError } from "@/lib/api/errors";

import { useUpdateUser } from "../api";
import { USER_ROLES, type UserRoleFilter } from "../filters";
import { type ManagedUser, roleName } from "../model";

const schema = z.object({
  name: z.string().trim().min(2, "Saisissez le nom complet.").max(120),
  username: z
    .string()
    .trim()
    .toLowerCase()
    .regex(/^[a-z][a-z0-9._-]{2,29}$/, "3 à 30 caractères : minuscules, chiffres, « . », « _ », « - »."),
  email: z.string().trim().toLowerCase().email("Adresse e-mail invalide.").max(254),
  role: z.enum(USER_ROLES),
});

type Values = z.infer<typeof schema>;
const FIELDS = ["name", "username", "email", "role"] as const;

/**
 * Modification d'un compte. Seuls les champs réellement modifiés sont envoyés (PATCH partiel) :
 * l'audit ne trace que les vrais changements, et une modification concurrente d'un autre champ
 * par un autre administrateur n'est pas écrasée.
 */
export function UserProfileForm({
  user,
  canEdit,
  assignable,
  canChangeRole,
}: {
  user: ManagedUser;
  canEdit: boolean;
  assignable: UserRoleFilter[];
  canChangeRole: boolean;
}) {
  const update = useUpdateUser(user.id);
  const currentRole = (user.roles[0] ?? "agent") as UserRoleFilter;
  const roleOptions = assignable.includes(currentRole) ? assignable : [currentRole, ...assignable];

  const form = useForm<Values>({
    resolver: zodResolver(schema),
    values: { name: user.name, username: user.username, email: user.email, role: currentRole },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    const { dirtyFields } = form.formState;
    const changes = Object.fromEntries(
      FIELDS.filter((field) => dirtyFields[field]).map((field) => [field, values[field]]),
    );

    if (Object.keys(changes).length === 0) return;

    try {
      await update.mutateAsync(changes);
      toast.success("Modifications enregistrées.");
    } catch (error) {
      if (!isApiError(error)) return void toast.error("Une erreur inattendue est survenue.");

      let mapped = false;
      for (const field of FIELDS) {
        const message = error.firstFieldError(field);
        if (message) {
          form.setError(field, { message });
          mapped = true;
        }
      }
      if (!mapped) toast.error(error.status === 403 ? "Vous ne pouvez pas modifier ce compte ainsi." : error.message);
    }
  });

  const { errors, isDirty, isSubmitting } = form.formState;

  return (
    <Card>
      <CardHeader>
        <CardTitle>Informations</CardTitle>
        <CardDescription>
          {canEdit ? "Identité et rôle du collaborateur." : "Vous ne pouvez pas modifier ce compte."}
        </CardDescription>
      </CardHeader>
      <CardContent>
        <form id="user-profile" onSubmit={onSubmit} noValidate>
          <fieldset disabled={!canEdit || isSubmitting} className="contents">
            <FieldGroup className="grid gap-5 sm:grid-cols-2">
              <Field data-invalid={errors.name ? true : undefined}>
                <FieldLabel htmlFor="profile-name">Nom complet</FieldLabel>
                <Input id="profile-name" aria-invalid={errors.name ? true : undefined} {...form.register("name")} />
                <FieldError errors={[errors.name]} />
              </Field>

              <Field data-invalid={errors.username ? true : undefined}>
                <FieldLabel htmlFor="profile-username">Identifiant</FieldLabel>
                <Input
                  id="profile-username"
                  autoCapitalize="none"
                  spellCheck={false}
                  aria-invalid={errors.username ? true : undefined}
                  {...form.register("username")}
                />
                <FieldError errors={[errors.username]} />
              </Field>

              <Field data-invalid={errors.email ? true : undefined}>
                <FieldLabel htmlFor="profile-email">Adresse e-mail</FieldLabel>
                <Input
                  id="profile-email"
                  type="email"
                  aria-invalid={errors.email ? true : undefined}
                  {...form.register("email")}
                />
                <FieldError errors={[errors.email]} />
              </Field>

              <Field data-invalid={errors.role ? true : undefined}>
                <FieldLabel htmlFor="profile-role">Rôle</FieldLabel>
                <Controller
                  control={form.control}
                  name="role"
                  render={({ field }) => (
                    <Select value={field.value} onValueChange={field.onChange} disabled={!canEdit || !canChangeRole}>
                      <SelectTrigger id="profile-role">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {roleOptions.map((role) => (
                          <SelectItem key={role} value={role} disabled={!assignable.includes(role)}>
                            {roleName(role)}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  )}
                />
                {canEdit && !canChangeRole && (
                  <FieldDescription>Vous ne pouvez pas modifier votre propre rôle.</FieldDescription>
                )}
                <FieldError errors={[errors.role]} />
              </Field>
            </FieldGroup>
          </fieldset>
        </form>
      </CardContent>
      {canEdit && (
        <CardFooter className="justify-end gap-2 border-t">
          <Button variant="ghost" disabled={!isDirty || isSubmitting} onClick={() => form.reset()}>
            Annuler
          </Button>
          <Button type="submit" form="user-profile" disabled={!isDirty || isSubmitting}>
            {isSubmitting && <Spinner data-icon="inline-start" />}
            Enregistrer
          </Button>
        </CardFooter>
      )}
    </Card>
  );
}
