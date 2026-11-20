"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, LockIcon, ShieldCheckIcon } from "lucide-react";
import { useMemo, useState } from "react";
import { toast } from "sonner";

import { ConfirmDialog } from "@/components/data/confirm-dialog";
import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Skeleton } from "@/components/ui/skeleton";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { meQuery } from "@/features/auth/api";
import { isApiError } from "@/lib/api/errors";
import { can } from "@/lib/auth/permissions";
import { cn } from "@/lib/utils";

import { permissionCatalogQuery, rolesQuery, useUpdateRolePermissions } from "../api";
import { type Matrix, type Permission, matrixChanges, matrixFrom, togglePermission } from "../model";

/**
 * Matrice rôles × permissions (US-0.6). Lecture pour tous les détenteurs de roles.view ;
 * modification réservée à roles.manage (Super Admin). Les changements sont regroupés dans un
 * brouillon, relus dans une confirmation, puis enregistrés rôle par rôle (chaque enregistrement
 * est audité côté API). La colonne Super Admin est verrouillée : il garde toujours tout.
 */
export function RolesPage() {
  const { data: actor } = useQuery(meQuery);
  const roles = useQuery(rolesQuery);
  const catalog = useQuery(permissionCatalogQuery);
  const update = useUpdateRolePermissions();
  const [draft, setDraft] = useState<Matrix | null>(null);

  const canManage = can(actor, "roles.manage");
  const saved = useMemo(() => matrixFrom(roles.data ?? []), [roles.data]);
  const current = draft ?? saved;
  const changes = draft ? matrixChanges(saved, draft) : [];
  const changeCount = changes.reduce((sum, change) => sum + change.added.length + change.removed.length, 0);

  const labels = useMemo(
    () => new Map(catalog.data?.flatMap((group) => group.permissions.map((p) => [p.name, p.label] as const)) ?? []),
    [catalog.data],
  );
  const roleLabel = (name: string) => roles.data?.find((role) => role.name === name)?.label ?? name;

  const save = async () => {
    const failures: string[] = [];

    for (const change of changes) {
      try {
        await update.mutateAsync({
          role: change.role,
          permissions: [...(draft?.get(change.role) ?? [])] as Permission[],
        });
      } catch (error) {
        failures.push(`${roleLabel(change.role)} : ${isApiError(error) ? (error.detail ?? error.message) : "échec"}`);
      }
    }

    setDraft(null);
    if (failures.length === 0) toast.success("Permissions enregistrées.");
    else failures.forEach((failure) => toast.error(failure));
  };

  if (roles.isError || catalog.isError) {
    return (
      <Alert variant="destructive" className="mx-auto max-w-6xl">
        <AlertCircleIcon />
        <AlertDescription>{(roles.error ?? catalog.error)?.message}</AlertDescription>
      </Alert>
    );
  }

  return (
    <div className="mx-auto grid max-w-6xl gap-6 pb-20">
      <PageHeader
        title="Rôles et permissions"
        description={
          canManage
            ? "Cochez les permissions de chaque rôle, puis enregistrez. Chaque modification est tracée."
            : "Consultation seule : seul le Super administrateur modifie les droits."
        }
      />

      {!roles.data || !catalog.data ? (
        <Skeleton className="h-96 w-full" />
      ) : (
        <div className="overflow-x-auto rounded-lg border bg-card">
          <Table>
            <TableHeader className="sticky top-0 z-10 bg-card">
              <TableRow className="hover:bg-transparent">
                <TableHead className="min-w-64">Permission</TableHead>
                {roles.data.map((role) => (
                  <TableHead key={role.name} className="min-w-28 text-center align-bottom">
                    <span className="grid justify-items-center gap-1 py-2">
                      <span className="flex items-center gap-1 font-semibold text-foreground">
                        {role.label}
                        {!role.editable && <LockIcon className="size-3" aria-label="Non modifiable" />}
                      </span>
                      <span className="text-xs font-normal">
                        {role.users_count ?? 0} compte{(role.users_count ?? 0) > 1 ? "s" : ""}
                      </span>
                      {role.requires_two_factor && (
                        <Badge variant="outline" className="gap-1 font-normal">
                          <ShieldCheckIcon className="size-3" aria-hidden />
                          2FA
                        </Badge>
                      )}
                    </span>
                  </TableHead>
                ))}
              </TableRow>
            </TableHeader>
            <TableBody>
              {catalog.data.map((group) => (
                <ModuleRows
                  key={group.module}
                  label={group.label}
                  permissions={group.permissions}
                  roles={roles.data}
                  matrix={current}
                  saved={saved}
                  canManage={canManage}
                  onToggle={(role, permission) => setDraft(togglePermission(current, role, permission))}
                />
              ))}
            </TableBody>
          </Table>
        </div>
      )}

      {changeCount > 0 && (
        <div className="fixed inset-x-0 bottom-4 z-20 mx-auto flex w-fit items-center gap-4 rounded-lg border bg-popover px-4 py-3 shadow-lg">
          <span className="text-sm">
            {changeCount} modification{changeCount > 1 ? "s" : ""} sur {changes.length} rôle
            {changes.length > 1 ? "s" : ""}
          </span>
          <Button variant="ghost" size="sm" onClick={() => setDraft(null)}>
            Annuler
          </Button>
          <ConfirmDialog
            trigger={<Button size="sm">Enregistrer</Button>}
            title="Confirmer les changements de droits"
            description={
              <ul className="grid gap-2 text-sm">
                {changes.map((change) => (
                  <li key={change.role}>
                    <span className="font-medium">{roleLabel(change.role)}</span>
                    {change.added.length > 0 && (
                      <span className="block text-success">
                        + {change.added.map((p) => labels.get(p) ?? p).join(", ")}
                      </span>
                    )}
                    {change.removed.length > 0 && (
                      <span className="block text-destructive">
                        − {change.removed.map((p) => labels.get(p) ?? p).join(", ")}
                      </span>
                    )}
                  </li>
                ))}
              </ul>
            }
            confirmLabel="Enregistrer"
            onConfirm={save}
          />
        </div>
      )}
    </div>
  );
}

function ModuleRows({
  label,
  permissions,
  roles,
  matrix,
  saved,
  canManage,
  onToggle,
}: {
  label: string;
  permissions: { name: string; label: string }[];
  roles: { name: string; label: string; editable: boolean }[];
  matrix: Matrix;
  saved: Matrix;
  canManage: boolean;
  onToggle: (role: string, permission: string) => void;
}) {
  return (
    <>
      <TableRow className="bg-muted/50 hover:bg-muted/50">
        <TableCell
          colSpan={roles.length + 1}
          className="py-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
        >
          {label}
        </TableCell>
      </TableRow>
      {permissions.map((permission) => (
        <TableRow key={permission.name}>
          <TableCell>
            <span className="grid leading-tight">
              <span>{permission.label}</span>
              <span className="font-mono text-xs text-muted-foreground">{permission.name}</span>
            </span>
          </TableCell>
          {roles.map((role) => {
            const checked = matrix.get(role.name)?.has(permission.name) ?? false;
            const changed = checked !== (saved.get(role.name)?.has(permission.name) ?? false);
            const disabled = !canManage || !role.editable;
            const id = `perm-${role.name}-${permission.name}`;

            const box = (
              <Checkbox
                id={id}
                checked={checked}
                disabled={disabled}
                aria-label={`${permission.label} — ${role.label}`}
                onCheckedChange={() => onToggle(role.name, permission.name)}
              />
            );

            return (
              <TableCell key={role.name} className={cn("text-center", changed && "bg-warning/10")}>
                {disabled && !role.editable ? (
                  <Tooltip>
                    <TooltipTrigger asChild>
                      <span className="inline-flex">{box}</span>
                    </TooltipTrigger>
                    <TooltipContent>Le Super administrateur possède toujours toutes les permissions.</TooltipContent>
                  </Tooltip>
                ) : (
                  box
                )}
              </TableCell>
            );
          })}
        </TableRow>
      ))}
    </>
  );
}
