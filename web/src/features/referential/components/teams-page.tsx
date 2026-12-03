"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertCircleIcon,
  FolderTreeIcon,
  PencilIcon,
  PlusIcon,
  PowerIcon,
  SearchIcon,
  ShieldUserIcon,
  TicketIcon,
  UsersIcon,
} from "lucide-react";
import { useMemo, useState } from "react";
import { toast } from "sonner";

import { ConfirmDialog } from "@/components/data/confirm-dialog";
import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardAction,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Field, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { ScrollArea } from "@/components/ui/scroll-area";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { isApiError } from "@/lib/api/errors";
import { ROLE_LABELS } from "@/lib/auth/permissions";
import { initials } from "@/lib/format/initials";

import {
  activeUsersQuery,
  adminCategoriesQuery,
  adminTeamsQuery,
  useCreateTeam,
  useSyncTeamCategories,
  useSyncTeamMembers,
  useUpdateTeam,
} from "../api";
import { type AdminTeam, toggleInSet } from "../model";

import { ChecklistDialog } from "./checklist-dialog";

const NONE = "none";
/** Rôles qui peuvent assigner des tickets, donc superviser une équipe (l'API revérifie). */
const SUPERVISOR_ROLES = new Set(["supervisor", "admin", "super-admin"]);

function errorMessage(error: unknown): string {
  return isApiError(error) ? (error.detail ?? error.message) : "Une erreur inattendue est survenue.";
}

/** Création ou modification : nom et superviseur. */
function TeamDialog({
  team,
  open,
  onOpenChange,
}: {
  team?: AdminTeam;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const users = useQuery({ ...activeUsersQuery, enabled: open });
  const create = useCreateTeam();
  const update = useUpdateTeam();
  const [name, setName] = useState(team?.name ?? "");
  const [supervisor, setSupervisor] = useState(team?.supervisor?.id ?? NONE);
  const [errors, setErrors] = useState<{ name?: string; supervisor?: string }>({});
  const [lastOpen, setLastOpen] = useState(open);

  // Réinitialisation à chaque ouverture, sans effet (état dérivé de la prop `open`).
  if (open !== lastOpen) {
    setLastOpen(open);
    if (open) {
      setName(team?.name ?? "");
      setSupervisor(team?.supervisor?.id ?? NONE);
      setErrors({});
    }
  }

  const candidates = (users.data ?? []).filter((user) => user.roles.some((role) => SUPERVISOR_ROLES.has(role)));
  const pending = create.isPending || update.isPending;

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const payload = { name: name.trim(), supervisor_id: supervisor === NONE ? null : supervisor };

    try {
      if (team) await update.mutateAsync({ id: team.id, ...payload });
      else await create.mutateAsync(payload);
      toast.success(team ? "Équipe mise à jour." : `Équipe « ${payload.name} » créée.`);
      onOpenChange(false);
    } catch (error) {
      if (isApiError(error) && (error.firstFieldError("name") || error.firstFieldError("supervisor_id"))) {
        setErrors({ name: error.firstFieldError("name"), supervisor: error.firstFieldError("supervisor_id") });
      } else {
        toast.error(errorMessage(error));
      }
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{team ? "Modifier l'équipe" : "Nouvelle équipe"}</DialogTitle>
          <DialogDescription>Une équipe est une file de traitement des tickets.</DialogDescription>
        </DialogHeader>
        <form id="team-dialog" onSubmit={submit} noValidate>
          <FieldGroup>
            <Field data-invalid={errors.name ? true : undefined}>
              <FieldLabel htmlFor="team-name">Nom</FieldLabel>
              <Input
                id="team-name"
                autoComplete="off"
                maxLength={80}
                value={name}
                aria-invalid={errors.name ? true : undefined}
                onChange={(event) => setName(event.target.value)}
              />
              <FieldError>{errors.name}</FieldError>
            </Field>
            <Field data-invalid={errors.supervisor ? true : undefined}>
              <FieldLabel htmlFor="team-supervisor">Superviseur</FieldLabel>
              <Select value={supervisor} onValueChange={setSupervisor}>
                <SelectTrigger id="team-supervisor" className="w-full">
                  <SelectValue placeholder={users.isPending ? "Chargement…" : undefined} />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={NONE}>Aucun</SelectItem>
                  {candidates.map((user) => (
                    <SelectItem key={user.id} value={user.id}>
                      {user.name} — {ROLE_LABELS[user.roles[0] ?? ""] ?? user.roles[0]}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <FieldError>{errors.supervisor}</FieldError>
            </Field>
          </FieldGroup>
        </form>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Annuler
          </Button>
          <Button type="submit" form="team-dialog" disabled={pending}>
            {pending && <Spinner data-icon="inline-start" />}
            {team ? "Enregistrer" : "Créer"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/**
 * Membres : liste complète cochable. Un utilisateur coché quitte son ancienne équipe ;
 * l'API remplace la liste en une transaction (aucun état intermédiaire visible).
 */
function MembersDialog({
  team,
  open,
  onOpenChange,
}: {
  team: AdminTeam;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const users = useQuery({ ...activeUsersQuery, enabled: open });
  const sync = useSyncTeamMembers();
  const [selected, setSelected] = useState<Set<string>>(() => new Set(team.members?.map((m) => m.id)));
  const [search, setSearch] = useState("");
  const [lastOpen, setLastOpen] = useState(open);

  if (open !== lastOpen) {
    setLastOpen(open);
    if (open) {
      setSelected(new Set(team.members?.map((m) => m.id)));
      setSearch("");
    }
  }

  const visible = useMemo(() => {
    const term = search.trim().toLowerCase();
    const all = users.data ?? [];

    return term === ""
      ? all
      : all.filter((user) => `${user.name} ${user.username} ${user.email}`.toLowerCase().includes(term));
  }, [users.data, search]);

  const save = async () => {
    try {
      await sync.mutateAsync({ id: team.id, userIds: [...selected] });
      toast.success(`Membres de « ${team.name} » mis à jour.`);
      onOpenChange(false);
    } catch (error) {
      toast.error(errorMessage(error));
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Membres de « {team.name} »</DialogTitle>
          <DialogDescription>
            Un collaborateur n&apos;appartient qu&apos;à une équipe : le cocher le retire de son équipe actuelle.
          </DialogDescription>
        </DialogHeader>

        <div className="relative">
          <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            type="search"
            aria-label="Filtrer les collaborateurs"
            placeholder="Nom, identifiant ou e-mail"
            className="pl-8"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
          />
        </div>

        <ScrollArea className="h-72 rounded-md border">
          {users.isPending ? (
            <div className="grid gap-2 p-3">
              {Array.from({ length: 5 }, (_, index) => (
                <Skeleton key={index} className="h-9 w-full" />
              ))}
            </div>
          ) : (
            <ul className="divide-y">
              {visible.map((user) => {
                const id = `member-${user.id}`;

                return (
                  <li key={user.id}>
                    <label htmlFor={id} className="flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-accent">
                      <Checkbox
                        id={id}
                        checked={selected.has(user.id)}
                        onCheckedChange={() => setSelected((current) => toggleInSet(current, user.id))}
                      />
                      <Avatar className="size-7">
                        <AvatarFallback className="text-[10px]">{initials(user.name)}</AvatarFallback>
                      </Avatar>
                      <span className="grid min-w-0 flex-1 leading-tight">
                        <span className="truncate text-sm font-medium">{user.name}</span>
                        <span className="truncate text-xs text-muted-foreground">
                          @{user.username} · {ROLE_LABELS[user.roles[0] ?? ""] ?? "Sans rôle"}
                        </span>
                      </span>
                    </label>
                  </li>
                );
              })}
            </ul>
          )}
        </ScrollArea>

        <DialogFooter className="items-center sm:justify-between">
          <span className="text-sm text-muted-foreground">
            {selected.size} membre{selected.size > 1 ? "s" : ""} sélectionné{selected.size > 1 ? "s" : ""}
          </span>
          <div className="flex gap-2">
            <Button variant="outline" onClick={() => onOpenChange(false)}>
              Annuler
            </Button>
            <Button onClick={() => void save()} disabled={sync.isPending}>
              {sync.isPending && <Spinner data-icon="inline-start" />}
              Enregistrer
            </Button>
          </div>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function TeamCard({ team }: { team: AdminTeam }) {
  const update = useUpdateTeam();
  const [editing, setEditing] = useState(false);
  const [members, setMembers] = useState(false);
  const [linking, setLinking] = useState(false);
  const categories = useQuery({ ...adminCategoriesQuery, enabled: linking });
  const syncCategories = useSyncTeamCategories();
  const memberList = team.members ?? [];

  // Arbre aplati : catégories puis leurs sous-catégories en retrait.
  const categoryItems = (categories.data ?? []).flatMap((root) => [
    { id: root.id, label: root.name, hint: root.is_active ? undefined : "Désactivée" },
    ...(root.children ?? []).map((child) => ({
      id: child.id,
      label: child.name,
      indent: true,
      hint: child.is_active ? undefined : "Désactivée",
    })),
  ]);

  return (
    <Card className={team.is_active ? undefined : "opacity-70"}>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          {team.name}
          {!team.is_active && <Badge variant="outline">Désactivée</Badge>}
        </CardTitle>
        <CardDescription className="flex items-center gap-1.5">
          <ShieldUserIcon className="size-3.5" aria-hidden />
          {team.supervisor ? team.supervisor.name : "Sans superviseur"}
        </CardDescription>
        <CardAction>
          <Button variant="ghost" size="icon" aria-label={`Modifier ${team.name}`} onClick={() => setEditing(true)}>
            <PencilIcon />
          </Button>
        </CardAction>
      </CardHeader>
      <CardContent className="grid gap-3">
        <div className="flex items-center gap-4 text-sm text-muted-foreground">
          <span className="flex items-center gap-1.5">
            <UsersIcon className="size-4" aria-hidden />
            {memberList.length} membre{memberList.length > 1 ? "s" : ""}
          </span>
          <span className="flex items-center gap-1.5">
            <TicketIcon className="size-4" aria-hidden />
            {team.open_tickets_count} ticket{team.open_tickets_count > 1 ? "s" : ""} ouvert
            {team.open_tickets_count > 1 ? "s" : ""}
          </span>
        </div>
        <p className="flex items-start gap-1.5 text-sm text-muted-foreground">
          <FolderTreeIcon className="mt-0.5 size-4 shrink-0" aria-hidden />
          {team.categories.length === 0 ? (
            "Catégories ouvertes à toutes les équipes uniquement"
          ) : (
            <span className="line-clamp-2">{team.categories.map((category) => category.name).join(" · ")}</span>
          )}
        </p>
        {memberList.length > 0 && (
          <div className="flex -space-x-2" aria-label="Membres">
            {memberList.slice(0, 8).map((member) => (
              <Avatar key={member.id} className="size-7 border-2 border-card" title={member.name}>
                <AvatarFallback className="text-[10px]">{initials(member.name)}</AvatarFallback>
              </Avatar>
            ))}
            {memberList.length > 8 && (
              <span className="flex size-7 items-center justify-center rounded-full border-2 border-card bg-muted text-[10px]">
                +{memberList.length - 8}
              </span>
            )}
          </div>
        )}
      </CardContent>
      <CardFooter className="gap-2">
        <Button variant="outline" size="sm" onClick={() => setMembers(true)}>
          <UsersIcon data-icon="inline-start" />
          Gérer les membres
        </Button>
        <Button variant="outline" size="sm" onClick={() => setLinking(true)}>
          <FolderTreeIcon data-icon="inline-start" />
          Catégories
        </Button>
        <ConfirmDialog
          trigger={
            <Button
              variant="ghost"
              size="sm"
              className={team.is_active ? "text-destructive hover:text-destructive" : undefined}
            >
              <PowerIcon data-icon="inline-start" />
              {team.is_active ? "Désactiver" : "Réactiver"}
            </Button>
          }
          title={team.is_active ? `Désactiver « ${team.name} » ?` : `Réactiver « ${team.name} » ?`}
          description={
            team.is_active
              ? "L'équipe ne recevra plus de tickets. Impossible tant qu'elle a des tickets ouverts."
              : "L'équipe pourra de nouveau recevoir des tickets."
          }
          confirmLabel={team.is_active ? "Désactiver" : "Réactiver"}
          destructive={team.is_active}
          onConfirm={async () => {
            try {
              await update.mutateAsync({ id: team.id, is_active: !team.is_active });
              toast.success(team.is_active ? "Équipe désactivée." : "Équipe réactivée.");
            } catch (error) {
              toast.error(errorMessage(error));
            }
          }}
        />
      </CardFooter>

      <TeamDialog team={team} open={editing} onOpenChange={setEditing} />
      <MembersDialog team={team} open={members} onOpenChange={setMembers} />
      <ChecklistDialog
        open={linking}
        onOpenChange={setLinking}
        title={`Catégories de « ${team.name} »`}
        description="Les agents de l'équipe ne verront que ces catégories (et celles ouvertes à toutes les équipes). Une sous-catégorie non cochée suit sa catégorie."
        items={categoryItems}
        loading={categories.isPending}
        initial={team.categories.map((category) => category.id)}
        emptySelectionHint="Aucune catégorie propre"
        saving={syncCategories.isPending}
        onSave={(ids) => {
          syncCategories.mutate(
            { id: team.id, categoryIds: ids },
            {
              onSuccess: () => {
                toast.success(`Catégories de « ${team.name} » mises à jour.`);
                setLinking(false);
              },
              onError: (error) => toast.error(errorMessage(error)),
            },
          );
        }}
      />
    </Card>
  );
}

/** Administration des équipes (US-1.9) : nom, superviseur, membres, activation. */
export function TeamsPage() {
  const teams = useQuery(adminTeamsQuery);
  const [creating, setCreating] = useState(false);

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      <PageHeader
        title="Équipes"
        description="Files de traitement des tickets, leur superviseur et leurs agents."
        actions={
          <Button onClick={() => setCreating(true)}>
            <PlusIcon data-icon="inline-start" />
            Nouvelle équipe
          </Button>
        }
      />

      {teams.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{teams.error.message}</AlertDescription>
        </Alert>
      ) : teams.isPending ? (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          {Array.from({ length: 3 }, (_, index) => (
            <Skeleton key={index} className="h-52" />
          ))}
        </div>
      ) : teams.data.length === 0 ? (
        <Empty className="border bg-card">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <UsersIcon />
            </EmptyMedia>
            <EmptyTitle>Aucune équipe</EmptyTitle>
            <EmptyDescription>Créez une équipe, puis ajoutez-y ses agents.</EmptyDescription>
          </EmptyHeader>
        </Empty>
      ) : (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          {teams.data.map((team) => (
            <TeamCard key={team.id} team={team} />
          ))}
        </div>
      )}

      <TeamDialog open={creating} onOpenChange={setCreating} />
    </div>
  );
}
