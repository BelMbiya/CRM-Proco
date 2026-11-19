"use client";

import { ArrowDownIcon, ArrowUpDownIcon, ArrowUpIcon, ShieldCheckIcon, UsersIcon } from "lucide-react";
import Link from "next/link";

import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Skeleton } from "@/components/ui/skeleton";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { initials } from "@/lib/format/initials";

import type { UserFilters, UserSort } from "../filters";
import { type ManagedUser, roleName } from "../model";

import { UserStatusBadge } from "./user-status-badge";

const dateTime = new Intl.DateTimeFormat("fr-FR", { dateStyle: "short", timeStyle: "short" });

type SortableColumn = "name" | "last_login_at" | "created_at";

function SortHeader({
  column,
  label,
  sort,
  onSort,
}: {
  column: SortableColumn;
  label: string;
  sort: UserSort;
  onSort: (sort: UserSort) => void;
}) {
  const active = sort === column || sort === `-${column}`;
  const descending = sort === `-${column}`;
  const Icon = !active ? ArrowUpDownIcon : descending ? ArrowDownIcon : ArrowUpIcon;

  return (
    <TableHead aria-sort={active ? (descending ? "descending" : "ascending") : "none"}>
      <Button
        variant="ghost"
        size="sm"
        className="-ml-2 h-7 font-medium text-muted-foreground"
        onClick={() => onSort((active && !descending ? `-${column}` : column) as UserSort)}
      >
        {label}
        <Icon data-icon="inline-end" className={active ? "text-foreground" : "opacity-50"} />
      </Button>
    </TableHead>
  );
}

export function UsersTable({
  users,
  filters,
  loading,
  onSort,
}: {
  users: ManagedUser[] | undefined;
  filters: UserFilters;
  loading: boolean;
  onSort: (sort: UserSort) => void;
}) {
  if (!loading && users?.length === 0) {
    return (
      <Empty className="border">
        <EmptyHeader>
          <EmptyMedia variant="icon">
            <UsersIcon />
          </EmptyMedia>
          <EmptyTitle>Aucun utilisateur</EmptyTitle>
          <EmptyDescription>Aucun compte ne correspond à ces critères.</EmptyDescription>
        </EmptyHeader>
      </Empty>
    );
  }

  return (
    <div className="overflow-hidden rounded-lg border bg-card">
      <Table>
        <TableHeader>
          <TableRow className="hover:bg-transparent">
            <SortHeader column="name" label="Utilisateur" sort={filters.sort} onSort={onSort} />
            <TableHead>Rôle</TableHead>
            <TableHead>Statut</TableHead>
            <TableHead className="text-center">2FA</TableHead>
            <SortHeader column="last_login_at" label="Dernière connexion" sort={filters.sort} onSort={onSort} />
          </TableRow>
        </TableHeader>
        <TableBody aria-busy={loading}>
          {!users
            ? Array.from({ length: 6 }, (_, index) => (
                <TableRow key={index}>
                  <TableCell colSpan={5}>
                    <Skeleton className="h-8 w-full" />
                  </TableCell>
                </TableRow>
              ))
            : users.map((user) => (
                <TableRow key={user.id} className={loading ? "opacity-60" : undefined}>
                  <TableCell>
                    <Link
                      href={`/administration/utilisateurs/${user.id}`}
                      className="flex items-center gap-3 rounded-md outline-offset-4"
                    >
                      <Avatar className="size-8">
                        <AvatarFallback className="text-xs">{initials(user.name)}</AvatarFallback>
                      </Avatar>
                      <span className="grid leading-tight">
                        <span className="font-medium hover:underline">{user.name}</span>
                        <span className="text-xs text-muted-foreground">
                          @{user.username} · {user.email}
                        </span>
                      </span>
                    </Link>
                  </TableCell>
                  <TableCell>{roleName(user.roles[0])}</TableCell>
                  <TableCell>
                    <UserStatusBadge user={user} />
                  </TableCell>
                  <TableCell className="text-center">
                    {user.two_factor_enabled ? (
                      <ShieldCheckIcon className="mx-auto size-4 text-success" aria-label="Activée" />
                    ) : (
                      <span className="text-muted-foreground" aria-label="Inactive">
                        —
                      </span>
                    )}
                  </TableCell>
                  <TableCell className="text-muted-foreground">
                    {user.last_login_at ? (
                      <time dateTime={user.last_login_at}>{dateTime.format(new Date(user.last_login_at))}</time>
                    ) : (
                      "Jamais"
                    )}
                  </TableCell>
                </TableRow>
              ))}
        </TableBody>
      </Table>
    </div>
  );
}
