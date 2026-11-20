"use client";

import { useQuery } from "@tanstack/react-query";
import { BookmarkIcon, BookmarkPlusIcon, Trash2Icon, UsersIcon } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";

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
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Field, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Spinner } from "@/components/ui/spinner";
import { meQuery } from "@/features/auth/api";
import { isApiError } from "@/lib/api/errors";
import { can } from "@/lib/auth/permissions";

import { type TicketFilters, toTicketSearchParams } from "../filters";
import { savedViewHref, savedViewsQuery, useCreateSavedView, useDeleteSavedView } from "../saved-views";

/**
 * Vues sauvegardées (US-2.6) : appliquer une vue en un clic, enregistrer les filtres courants
 * (en la partageant à l'équipe pour un superviseur), supprimer ses propres vues.
 */
export function SavedViewsMenu({ filters }: { filters: TicketFilters }) {
  const router = useRouter();
  const { data: user } = useQuery(meQuery);
  const views = useQuery(savedViewsQuery);
  const create = useCreateSavedView();
  const remove = useDeleteSavedView();
  const [saving, setSaving] = useState(false);
  const [name, setName] = useState("");
  const [shared, setShared] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const canShare = can(user, "tickets.assign") && Boolean(user?.team);
  const list = views.data ?? [];

  const save = async (event: React.FormEvent) => {
    event.preventDefault();
    try {
      await create.mutateAsync({ name: name.trim(), query: toTicketSearchParams(filters).toString(), shared });
      toast.success(`Vue « ${name.trim()} » enregistrée.`);
      setSaving(false);
      setName("");
      setShared(false);
    } catch (cause) {
      setError(
        isApiError(cause)
          ? (cause.firstFieldError("name") ?? cause.firstFieldError("query") ?? cause.message)
          : "Enregistrement impossible.",
      );
    }
  };

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="outline">
            <BookmarkIcon data-icon="inline-start" />
            Vues
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" className="w-72">
          <DropdownMenuLabel>Vues enregistrées</DropdownMenuLabel>
          {list.length === 0 && (
            <p className="px-2 py-1.5 text-sm text-muted-foreground">Aucune vue pour l&apos;instant.</p>
          )}
          {list.map((view) => (
            <DropdownMenuItem
              key={view.id}
              className="gap-2"
              onSelect={() => router.replace(savedViewHref(view), { scroll: false })}
            >
              {view.shared ? (
                <UsersIcon className="text-muted-foreground" aria-label="Partagée à l'équipe" />
              ) : (
                <BookmarkIcon className="text-muted-foreground" />
              )}
              <span className="flex-1 truncate">{view.name}</span>
              {view.owned && (
                <Button
                  variant="ghost"
                  size="icon"
                  className="size-6"
                  aria-label={`Supprimer la vue ${view.name}`}
                  onClick={(event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    remove.mutate(view.id, { onSuccess: () => toast.success("Vue supprimée.") });
                  }}
                >
                  <Trash2Icon />
                </Button>
              )}
            </DropdownMenuItem>
          ))}
          <DropdownMenuSeparator />
          <DropdownMenuItem onSelect={() => setSaving(true)}>
            <BookmarkPlusIcon />
            Enregistrer la vue actuelle…
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>

      <Dialog
        open={saving}
        onOpenChange={(open) => {
          setSaving(open);
          if (!open) setError(null);
        }}
      >
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>Enregistrer la vue</DialogTitle>
            <DialogDescription>Les filtres et la recherche actuels seront retrouvables en un clic.</DialogDescription>
          </DialogHeader>
          <form id="save-view" onSubmit={save} noValidate>
            <FieldGroup>
              <Field data-invalid={error ? true : undefined}>
                <FieldLabel htmlFor="view-name">Nom</FieldLabel>
                <Input
                  id="view-name"
                  maxLength={60}
                  autoComplete="off"
                  value={name}
                  aria-invalid={error ? true : undefined}
                  onChange={(event) => {
                    setName(event.target.value);
                    setError(null);
                  }}
                />
                <FieldError>{error}</FieldError>
              </Field>
              {canShare && (
                <div className="flex items-center gap-2">
                  <Checkbox
                    id="view-shared"
                    checked={shared}
                    onCheckedChange={(checked) => setShared(checked === true)}
                  />
                  <Label htmlFor="view-shared" className="font-normal">
                    Partager à toute mon équipe
                  </Label>
                </div>
              )}
            </FieldGroup>
          </form>
          <DialogFooter>
            <Button variant="outline" onClick={() => setSaving(false)}>
              Annuler
            </Button>
            <Button type="submit" form="save-view" disabled={create.isPending || name.trim() === ""}>
              {create.isPending && <Spinner data-icon="inline-start" />}
              Enregistrer
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
