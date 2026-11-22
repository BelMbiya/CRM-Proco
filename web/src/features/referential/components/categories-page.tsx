"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertCircleIcon,
  ArrowDownIcon,
  ArrowUpIcon,
  EyeIcon,
  EyeOffIcon,
  FolderTreeIcon,
  MoreHorizontalIcon,
  PencilIcon,
  PlusIcon,
  Trash2Icon,
  UsersIcon,
} from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Skeleton } from "@/components/ui/skeleton";
import { isApiError } from "@/lib/api/errors";
import { cn } from "@/lib/utils";

import {
  adminCategoriesQuery,
  adminTeamsQuery,
  useCreateCategory,
  useDeleteCategory,
  useReorderCategories,
  useSyncCategoryTeams,
  useUpdateCategory,
} from "../api";
import { type AdminCategory, categoryScope, isDeletable, moveItem, totalTickets } from "../model";

import { ChecklistDialog } from "./checklist-dialog";
import { NameDialog } from "./name-dialog";

type DialogState =
  { kind: "create"; parent: AdminCategory | null } | { kind: "rename"; category: AdminCategory } | null;

function errorMessage(error: unknown): string {
  return isApiError(error) ? (error.detail ?? error.message) : "Une erreur inattendue est survenue.";
}

/**
 * Ligne d'une catégorie : ordre (monter/descendre), état, usage et actions. Une catégorie
 * utilisée ne propose jamais « Supprimer » — seulement « Désactiver » (règle de l'API).
 */
function CategoryRow({
  category,
  parent,
  siblings,
  index,
  isRoot,
  onDialog,
}: {
  category: AdminCategory;
  parent: AdminCategory | null;
  siblings: AdminCategory[];
  index: number;
  isRoot: boolean;
  onDialog: (state: DialogState) => void;
}) {
  const update = useUpdateCategory();
  const reorder = useReorderCategories();
  const remove = useDeleteCategory();
  const syncTeams = useSyncCategoryTeams();
  const [linking, setLinking] = useState(false);
  const teams = useQuery({ ...adminTeamsQuery, enabled: linking });
  const scope = categoryScope(category, parent);

  const move = async (delta: -1 | 1) => {
    const ids = moveItem(
      siblings.map((sibling) => sibling.id),
      index,
      delta,
    );
    try {
      await reorder.mutateAsync({ parent_id: category.parent_id, ids });
    } catch (error) {
      toast.error(errorMessage(error));
    }
  };

  const toggle = async () => {
    try {
      await update.mutateAsync({ id: category.id, is_active: !category.is_active });
      toast.success(category.is_active ? `« ${category.name} » désactivée.` : `« ${category.name} » réactivée.`);
    } catch (error) {
      toast.error(errorMessage(error));
    }
  };

  const destroy = async () => {
    try {
      await remove.mutateAsync(category.id);
      toast.success(`« ${category.name} » supprimée.`);
    } catch (error) {
      toast.error(errorMessage(error));
    }
  };

  const count = isRoot ? totalTickets(category) : category.tickets_count;

  return (
    <div
      className={cn(
        "flex items-center gap-2 py-2",
        isRoot ? "px-4" : "border-t pr-4 pl-10",
        !category.is_active && "text-muted-foreground",
      )}
    >
      <div className="flex shrink-0 flex-col">
        <Button
          variant="ghost"
          size="icon"
          className="size-5"
          aria-label={`Monter ${category.name}`}
          disabled={index === 0 || reorder.isPending}
          onClick={() => void move(-1)}
        >
          <ArrowUpIcon className="size-3" />
        </Button>
        <Button
          variant="ghost"
          size="icon"
          className="size-5"
          aria-label={`Descendre ${category.name}`}
          disabled={index === siblings.length - 1 || reorder.isPending}
          onClick={() => void move(1)}
        >
          <ArrowDownIcon className="size-3" />
        </Button>
      </div>

      <span className={cn("min-w-0 flex-1 truncate", isRoot && "font-medium")}>{category.name}</span>
      {!category.is_active && <Badge variant="outline">Désactivée</Badge>}
      <button
        type="button"
        onClick={() => setLinking(true)}
        title="Équipes qui voient cette catégorie à la saisie d'un ticket"
        className={cn(
          "hidden max-w-56 items-center gap-1 truncate rounded-md px-1.5 py-0.5 text-xs outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring sm:inline-flex",
          scope.kind === "own" ? "text-foreground" : "text-muted-foreground",
        )}
      >
        <UsersIcon className="size-3.5 shrink-0" aria-hidden />
        <span className="truncate">{scope.kind === "inherited" ? `Hérite : ${scope.label}` : scope.label}</span>
      </button>
      <span className="w-24 text-right text-xs text-muted-foreground tabular-nums">
        {count} ticket{count > 1 ? "s" : ""}
      </span>

      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="ghost" size="icon" aria-label={`Actions pour ${category.name}`}>
            <MoreHorizontalIcon />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
          {isRoot && (
            <DropdownMenuItem onSelect={() => onDialog({ kind: "create", parent: category })}>
              <PlusIcon />
              Ajouter une sous-catégorie
            </DropdownMenuItem>
          )}
          <DropdownMenuItem onSelect={() => onDialog({ kind: "rename", category })}>
            <PencilIcon />
            Renommer
          </DropdownMenuItem>
          <DropdownMenuItem onSelect={() => setLinking(true)}>
            <UsersIcon />
            Équipes…
          </DropdownMenuItem>
          <DropdownMenuItem onSelect={() => void toggle()}>
            {category.is_active ? <EyeOffIcon /> : <EyeIcon />}
            {category.is_active ? "Désactiver" : "Réactiver"}
          </DropdownMenuItem>
          {isDeletable(category) && (
            <>
              <DropdownMenuSeparator />
              <DropdownMenuItem variant="destructive" onSelect={() => void destroy()}>
                <Trash2Icon />
                Supprimer
              </DropdownMenuItem>
            </>
          )}
        </DropdownMenuContent>
      </DropdownMenu>

      <ChecklistDialog
        open={linking}
        onOpenChange={setLinking}
        title={`Équipes de « ${category.name} »`}
        description={
          isRoot
            ? "Seuls les agents des équipes cochées verront cette catégorie et ses sous-catégories (sauf rattachement propre)."
            : `Sans équipe cochée, la sous-catégorie suit sa catégorie « ${parent?.name ?? ""} ».`
        }
        items={(teams.data ?? []).map((team) => ({
          id: team.id,
          label: team.name,
          hint: team.is_active ? undefined : "Équipe désactivée",
        }))}
        loading={teams.isPending}
        initial={category.teams.map((team) => team.id)}
        emptySelectionHint={isRoot ? "Ouverte à toutes les équipes" : "Suit sa catégorie parente"}
        saving={syncTeams.isPending}
        onSave={(ids) => {
          syncTeams.mutate(
            { id: category.id, teamIds: ids },
            {
              onSuccess: () => {
                toast.success(`Équipes de « ${category.name} » mises à jour.`);
                setLinking(false);
              },
              onError: (error) => toast.error(errorMessage(error)),
            },
          );
        }}
      />
    </div>
  );
}

/**
 * Administration de l'arbre des catégories (US-1.9) : deux niveaux, ordre d'affichage,
 * désactivation plutôt que suppression dès qu'une catégorie a servi.
 */
export function CategoriesPage() {
  const categories = useQuery(adminCategoriesQuery);
  const create = useCreateCategory();
  const update = useUpdateCategory();
  const [dialog, setDialog] = useState<DialogState>(null);

  const roots = categories.data ?? [];

  return (
    <div className="mx-auto grid max-w-4xl gap-6">
      <PageHeader
        title="Catégories de plaintes"
        description="Classement proposé aux agents à la création d'un ticket. Une catégorie utilisée se désactive, elle ne se supprime pas."
        actions={
          <Button onClick={() => setDialog({ kind: "create", parent: null })}>
            <PlusIcon data-icon="inline-start" />
            Nouvelle catégorie
          </Button>
        }
      />

      {categories.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{categories.error.message}</AlertDescription>
        </Alert>
      ) : categories.isPending ? (
        <div className="grid gap-3">
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className="h-16 w-full" />
          ))}
        </div>
      ) : roots.length === 0 ? (
        <Empty className="border bg-card">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <FolderTreeIcon />
            </EmptyMedia>
            <EmptyTitle>Aucune catégorie</EmptyTitle>
            <EmptyDescription>
              Créez les grandes familles de plaintes (facturation, réseau, livraison…).
            </EmptyDescription>
          </EmptyHeader>
        </Empty>
      ) : (
        <div className="grid gap-3">
          {roots.map((root, index) => (
            <section key={root.id} className="overflow-hidden rounded-lg border bg-card" aria-label={root.name}>
              <CategoryRow category={root} parent={null} siblings={roots} index={index} isRoot onDialog={setDialog} />
              {(root.children ?? []).map((child, childIndex) => (
                <CategoryRow
                  key={child.id}
                  category={child}
                  parent={root}
                  siblings={root.children ?? []}
                  index={childIndex}
                  isRoot={false}
                  onDialog={setDialog}
                />
              ))}
            </section>
          ))}
        </div>
      )}

      <NameDialog
        open={dialog !== null}
        onOpenChange={(open) => !open && setDialog(null)}
        title={
          dialog?.kind === "rename"
            ? "Renommer la catégorie"
            : dialog?.parent
              ? `Nouvelle sous-catégorie de « ${dialog.parent.name} »`
              : "Nouvelle catégorie"
        }
        description={dialog?.kind === "rename" ? "Les tickets existants affichent aussitôt le nouveau nom." : undefined}
        label="Nom"
        initial={dialog?.kind === "rename" ? dialog.category.name : ""}
        submitLabel={dialog?.kind === "rename" ? "Renommer" : "Créer"}
        onSubmit={async (name) => {
          if (dialog?.kind === "rename") {
            await update.mutateAsync({ id: dialog.category.id, name });
            toast.success("Catégorie renommée.");
          } else {
            await create.mutateAsync({ name, parent_id: dialog?.parent?.id ?? null });
            toast.success(`Catégorie « ${name} » créée.`);
          }
        }}
      />
    </div>
  );
}
