"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { UserPlusIcon } from "lucide-react";
import { useState } from "react";
import { Controller, useForm } from "react-hook-form";
import { toast } from "sonner";
import { z } from "zod";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Spinner } from "@/components/ui/spinner";
import { isApiError } from "@/lib/api/errors";
import type { CurrentUser } from "@/lib/auth/permissions";

import { useCreateUser } from "../api";
import { USER_ROLES } from "../filters";
import { assignableRoles, roleName } from "../model";

import { type TemporaryCredentials, TemporaryPasswordReveal } from "./temporary-password-reveal";

/** Mêmes règles que l'API (App\Rules\Username) : retour immédiat, l'API revalide tout. */
const USERNAME = /^[a-z][a-z0-9._-]{2,29}$/;

const schema = z.object({
  name: z.string().trim().min(2, "Saisissez le nom complet.").max(120),
  username: z
    .string()
    .trim()
    .toLowerCase()
    .regex(USERNAME, "3 à 30 caractères : minuscules, chiffres, « . », « _ », « - », en commençant par une lettre."),
  email: z.string().trim().toLowerCase().email("Adresse e-mail invalide.").max(254),
  role: z.enum(USER_ROLES, { message: "Choisissez un rôle." }),
});

type Values = z.infer<typeof schema>;
const FIELDS = ["name", "username", "email", "role"] as const;

/**
 * Création d'un compte : l'API génère un mot de passe temporaire, montré ici une seule fois,
 * que la personne remplacera à sa première connexion (aucun e-mail).
 */
export function CreateUserDialog({ actor }: { actor: CurrentUser }) {
  const [open, setOpen] = useState(false);
  const [created, setCreated] = useState<TemporaryCredentials | null>(null);
  const invite = useCreateUser();
  const roles = assignableRoles(actor);

  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { name: "", username: "", email: "", role: "agent" },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    try {
      const { user, temporary } = await invite.mutateAsync(values);
      toast.success(`Compte de ${user.name} créé.`);
      form.reset();
      setCreated({
        login: user.username,
        password: temporary.temporary_password,
        expiresAt: temporary.temporary_password_expires_at,
      });
    } catch (error) {
      if (!isApiError(error)) {
        toast.error("Une erreur inattendue est survenue.");
        return;
      }

      let mapped = false;
      for (const field of FIELDS) {
        const message = error.firstFieldError(field);
        if (message) {
          form.setError(field, { message }, { shouldFocus: !mapped });
          mapped = true;
        }
      }

      if (!mapped) toast.error(error.status === 403 ? "Vous ne pouvez pas attribuer ce rôle." : error.message);
    }
  });

  const { errors, isSubmitting } = form.formState;

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (!next) {
          form.reset();
          // Le mot de passe disparaît de la mémoire de la page à la fermeture.
          setCreated(null);
        }
      }}
    >
      <DialogTrigger asChild>
        <Button>
          <UserPlusIcon data-icon="inline-start" />
          Créer un utilisateur
        </Button>
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        {created ? (
          <>
            <DialogHeader>
              <DialogTitle>Compte créé</DialogTitle>
              <DialogDescription>Communiquez ces identifiants à la personne.</DialogDescription>
            </DialogHeader>
            <TemporaryPasswordReveal credentials={created} />
            <DialogFooter>
              <Button
                onClick={() => {
                  setOpen(false);
                  setCreated(null);
                }}
              >
                J&apos;ai noté le mot de passe
              </Button>
            </DialogFooter>
          </>
        ) : (
          <>
            <DialogHeader>
              <DialogTitle>Créer un utilisateur</DialogTitle>
              <DialogDescription>
                Un mot de passe temporaire est généré ; la personne le remplacera à sa première connexion.
              </DialogDescription>
            </DialogHeader>

            <form id="invite-user" onSubmit={onSubmit} noValidate>
              <FieldGroup>
                <Field data-invalid={errors.name ? true : undefined}>
                  <FieldLabel htmlFor="invite-name">Nom complet</FieldLabel>
                  <Input
                    id="invite-name"
                    autoComplete="off"
                    aria-invalid={errors.name ? true : undefined}
                    {...form.register("name")}
                  />
                  <FieldError errors={[errors.name]} />
                </Field>

                <Field data-invalid={errors.username ? true : undefined}>
                  <FieldLabel htmlFor="invite-username">Identifiant</FieldLabel>
                  <Input
                    id="invite-username"
                    autoComplete="off"
                    autoCapitalize="none"
                    spellCheck={false}
                    placeholder="prenom.nom"
                    aria-invalid={errors.username ? true : undefined}
                    {...form.register("username")}
                  />
                  <FieldDescription>Permet de se connecter sans saisir l&apos;e-mail.</FieldDescription>
                  <FieldError errors={[errors.username]} />
                </Field>

                <Field data-invalid={errors.email ? true : undefined}>
                  <FieldLabel htmlFor="invite-email">Adresse e-mail</FieldLabel>
                  <Input
                    id="invite-email"
                    type="email"
                    autoComplete="off"
                    aria-invalid={errors.email ? true : undefined}
                    {...form.register("email")}
                  />
                  <FieldError errors={[errors.email]} />
                </Field>

                <Field data-invalid={errors.role ? true : undefined}>
                  <FieldLabel htmlFor="invite-role">Rôle</FieldLabel>
                  <Controller
                    control={form.control}
                    name="role"
                    render={({ field }) => (
                      <Select value={field.value} onValueChange={field.onChange}>
                        <SelectTrigger id="invite-role" aria-invalid={errors.role ? true : undefined}>
                          <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                          {roles.map((role) => (
                            <SelectItem key={role} value={role}>
                              {roleName(role)}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    )}
                  />
                  <FieldError errors={[errors.role]} />
                </Field>
              </FieldGroup>
            </form>

            <DialogFooter>
              <Button variant="outline" onClick={() => setOpen(false)}>
                Annuler
              </Button>
              <Button type="submit" form="invite-user" disabled={isSubmitting}>
                {isSubmitting && <Spinner data-icon="inline-start" />}
                Créer le compte
              </Button>
            </DialogFooter>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}
